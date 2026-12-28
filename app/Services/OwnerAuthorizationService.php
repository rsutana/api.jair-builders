<?php

namespace App\Services;

use App\Data\RequiredAuthorization;
use App\Exceptions\BusinessRuleException;
use App\Models\Lookups\DocumentType;
use App\Models\Lookups\Role;
use App\Models\OwnerAuthorization;
use App\Models\Store;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

class OwnerAuthorizationService
{
    public const MAX_PIN_ATTEMPTS = 3;

    public const LOCK_SECONDS = 300;

    /**
     * Wrong PINs a person may enter in a day. Without it, 3 tries every 5 minutes find a 4-digit PIN within days.
     */
    public const MAX_PIN_ATTEMPTS_PER_DAY = 15;

    public const VALID_MINUTES = 5;

    public function __construct(
        private DocumentNumberService $numbers,
        private AuditService $audit,
        private SecurityLog $security,
    ) {}

    /**
     * An Owner enters their PIN on the clerk's screen to approve one action, valid in that store only.
     *
     * @param  array<string, mixed>  $context
     */
    public function authorizeWithPin(User $requester, Store $store, string $pin, string $action, string $reason, array $context = [], ?float $amount = null): OwnerAuthorization
    {
        $key = $this->limiterKey($requester);
        $dayKey = $this->dayLimiterKey($requester);

        if (RateLimiter::tooManyAttempts($dayKey, self::MAX_PIN_ATTEMPTS_PER_DAY)) {
            throw $this->lockedUntilTomorrow($dayKey);
        }

        if (RateLimiter::tooManyAttempts($key, self::MAX_PIN_ATTEMPTS)) {
            $seconds = RateLimiter::availableIn($key);

            throw BusinessRuleException::locked("PIN pad locked after too many wrong PINs. Try again in {$this->minutes($seconds)}.", $seconds);
        }

        $owner = User::query()
            ->whereIn('role', Role::cached()->keys()->filter(fn (string $code): bool => in_array('authorize-overrides', Role::permissionsFor($code), true))->all())
            ->where('is_active', true)
            ->whereNotNull('pin')
            ->get()
            ->first(fn (User $candidate): bool => Hash::check($pin, (string) $candidate->pin) && $candidate->canAccessStore($store->id));

        if ($owner === null) {
            $this->security->warning('owner-pin.wrong', $requester);
            RateLimiter::hit($key, self::LOCK_SECONDS);

            if (RateLimiter::hit($dayKey, max(1, (int) now()->diffInSeconds(now()->endOfDay()))) >= self::MAX_PIN_ATTEMPTS_PER_DAY) {
                $this->audit->record($requester, 'authorization.pin_locked', $requester, [], ['until' => 'tomorrow']);

                throw $this->lockedUntilTomorrow($dayKey);
            }

            $left = RateLimiter::remaining($key, self::MAX_PIN_ATTEMPTS);

            if ($left <= 0) {
                $this->audit->record($requester, 'authorization.pin_locked', $requester);

                throw BusinessRuleException::locked('Wrong PIN. The PIN pad is locked for 5 minutes.', self::LOCK_SECONDS);
            }

            throw new BusinessRuleException(
                "Wrong PIN. {$left} ".($left === 1 ? 'try' : 'tries').' left before a 5-minute lock.',
                ['pin' => ['Wrong PIN.']],
                meta: ['tries_left' => $left],
            );
        }

        RateLimiter::clear($key);

        return $this->create($requester, $store, $owner, $action, $reason, $context, $amount);
    }

    /**
     * Ensure every required override is covered. Clerks must supply PIN authorizations;
     * an Owner's own actions are approved by themselves and logged the same way.
     *
     * @param  list<RequiredAuthorization>  $required
     * @param  list<int>  $authorizationIds
     */
    public function consume(User $requester, Store $store, array $required, array $authorizationIds, Model $usedFor, ?string $ownerReason = null): void
    {
        if ($required === []) {
            return;
        }

        if ($requester->canAuthorizeOverrides()) {
            foreach ($required as $need) {
                $this->create($requester, $store, $requester, $need->action, $ownerReason ?: 'Owner override', $need->context(), $need->amount)
                    ->forceFill(['used_at' => now()])
                    ->usedFor()->associate($usedFor)
                    ->save();
            }

            return;
        }

        $available = OwnerAuthorization::query()
            ->whereIn('id', $authorizationIds)
            ->inStores([$store->id])
            ->where('requested_by', $requester->id)
            ->whereNull('used_at')
            ->where('expires_at', '>', now())
            ->lockForUpdate()
            ->get();

        $missing = [];

        foreach ($required as $need) {
            $index = $available->search(fn (OwnerAuthorization $auth): bool => $this->matches($auth, $need));

            if ($index === false) {
                $missing[] = $need->message;

                continue;
            }

            $auth = $available->pull($index);
            // The amount and context the server worked out replace what the browser said they were.
            $auth->forceFill(['used_at' => now(), 'amount' => $need->amount, 'context' => [...$need->context(), 'approved' => $auth->context]])->usedFor()->associate($usedFor)->save();
        }

        if ($missing !== []) {
            throw new BusinessRuleException(
                'Owner authorization needed: '.implode(' ', $missing),
                ['authorizations' => $missing],
                meta: ['required_authorizations' => array_map(fn (RequiredAuthorization $need): array => $need->toArray(), $required)],
            );
        }
    }

    public function matches(OwnerAuthorization $auth, RequiredAuthorization $need): bool
    {
        if ($auth->action !== $need->action) {
            return false;
        }

        $context = $auth->context ?? [];

        foreach (['product_id' => $need->productId, 'sale_id' => $need->saleId] as $key => $expected) {
            if ($expected !== null && (int) ($context[$key] ?? 0) !== $expected) {
                return false;
            }
        }

        foreach ($need->thresholds as $key => $value) {
            if ((float) ($context[$key] ?? -1) + 0.0001 < $value) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function create(User $requester, Store $store, User $owner, string $action, string $reason, array $context, ?float $amount): OwnerAuthorization
    {
        return OwnerAuthorization::query()->create([
            'number' => $this->numbers->next(DocumentType::AUTHORIZATION, $store),
            'store_id' => $store->id,
            'action' => $action,
            'reason' => $reason,
            'requested_by' => $requester->id,
            'authorized_by' => $owner->id,
            'context' => $context,
            'amount' => $amount,
            'expires_at' => now()->addMinutes(self::VALID_MINUTES),
        ]);
    }

    private function limiterKey(User $requester): string
    {
        return 'owner-pin:'.$requester->id;
    }

    private function dayLimiterKey(User $requester): string
    {
        return 'owner-pin-day:'.$requester->id;
    }

    private function lockedUntilTomorrow(string $key): BusinessRuleException
    {
        return BusinessRuleException::locked('Too many wrong PINs today. The PIN pad is locked until tomorrow.', RateLimiter::availableIn($key));
    }

    private function minutes(int $seconds): string
    {
        $minutes = (int) ceil($seconds / 60);

        return $minutes.' '.($minutes === 1 ? 'minute' : 'minutes');
    }
}
