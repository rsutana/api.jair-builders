<?php

namespace App\Http\Requests\Auth;

use App\Exceptions\BusinessRuleException;
use App\Models\User;
use App\Services\AuditService;
use App\Services\SecurityLog;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Wrong tries lock for 15 minutes, for both ways to sign in: five for one account from one address. The two
 * wider limits stop guessing from many addresses, and one address trying many accounts; they are higher so
 * that a stranger can't easily lock the Owner out, and a store with one connection can't lock itself out.
 */
trait LocksAfterFailedAttempts
{
    public const MAX_ATTEMPTS = 5;

    public const MAX_ACCOUNT_ATTEMPTS = 25;

    public const MAX_ADDRESS_ATTEMPTS = 50;

    public const LOCK_SECONDS = 900;

    /**
     * What names the account in the limits when nobody has it.
     */
    abstract protected function accountName(): string;

    protected function ensureIsNotLocked(?User $user): void
    {
        foreach ($this->limits($user) as $key => $max) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                $seconds = RateLimiter::availableIn($key);
                $minutes = (int) ceil($seconds / 60);

                throw BusinessRuleException::locked("Too many failed attempts. Sign-in is locked for {$minutes} more ".($minutes === 1 ? 'minute' : 'minutes').'.', $seconds);
            }
        }
    }

    /**
     * Takes as long for an account nobody has as for a real one, so the time doesn't tell them apart.
     */
    protected function secretMatches(string $secret, ?string $hash): bool
    {
        $isMatch = Hash::check($secret, $hash ?? $this->hashOfNothing());

        return $isMatch && $hash !== null;
    }

    protected function recordFailedAttempt(?User $user): void
    {
        app(SecurityLog::class)->warning('sign-in.failed', $user);

        $isLocked = false;

        foreach ($this->limits($user) as $key => $max) {
            $isLocked = RateLimiter::hit($key, self::LOCK_SECONDS) === $max || $isLocked;
        }

        if ($isLocked) {
            app(SecurityLog::class)->warning('sign-in.locked', $user);

            if ($user !== null) {
                app(AuditService::class)->record(null, 'auth.locked', $user);
            }
        }
    }

    /**
     * The limit of the address stays: signing in once must not buy more tries at other accounts.
     */
    protected function clearFailedAttempts(User $user): void
    {
        RateLimiter::clear($this->accountKey($user).'|'.$this->ip());
        RateLimiter::clear($this->accountKey($user));
    }

    /**
     * @return array<string, int> tries allowed by limiter key
     */
    private function limits(?User $user): array
    {
        return [
            $this->accountKey($user).'|'.$this->ip() => self::MAX_ATTEMPTS,
            $this->accountKey($user) => self::MAX_ACCOUNT_ATTEMPTS,
            'sign-in-from:'.$this->ip() => self::MAX_ADDRESS_ATTEMPTS,
        ];
    }

    /**
     * By id, so username and email don't count apart.
     */
    private function accountKey(?User $user): string
    {
        return $user === null ? 'sign-in:'.sha1($this->accountName()) : 'sign-in:#'.$user->id;
    }

    private function hashOfNothing(): string
    {
        return sprintf('$2y$%02d$', (int) config('hashing.bcrypt.rounds', 12)).'92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi.';
    }
}
