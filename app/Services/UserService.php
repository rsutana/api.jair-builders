<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Exceptions\BusinessRuleException;
use App\Models\User;
use Illuminate\Support\Str;

class UserService
{
    public function __construct(private AuditService $audit) {}

    /**
     * Create an account with a temporary password the Owner shares in person.
     *
     * @param  array{name: string, username: string, email: string|null, role: string, pin: string|null}  $data
     * @return array{user: User, temporary_password: string}
     */
    public function create(User $actor, array $data): array
    {
        $password = $this->temporaryPassword();
        $user = User::query()->create([
            'name' => $data['name'],
            'username' => Str::lower($data['username']),
            'email' => $data['email'] ? Str::lower($data['email']) : null,
            'role' => UserRole::from($data['role']),
            'pin' => $data['role'] === UserRole::Owner->value ? $data['pin'] : null,
            'password' => $password,
            'must_change_password' => true,
        ]);
        $this->audit->record($actor, 'user.created', $user, [], ['username' => $user->username, 'role' => $user->role->value]);

        return ['user' => $user, 'temporary_password' => $password];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(User $actor, User $user, array $data): User
    {
        $becomesInactive = array_key_exists('is_active', $data) && ! $data['is_active'];
        $losesOwner = array_key_exists('role', $data) && $data['role'] !== UserRole::Owner->value;

        if ($user->isOwner() && $user->is_active && ($becomesInactive || $losesOwner) && $this->activeOwners() <= 1) {
            throw new BusinessRuleException('At least one active Owner is required. Add another Owner first.');
        }

        if ($becomesInactive && $actor->is($user)) {
            throw new BusinessRuleException('You can’t deactivate your own account.');
        }

        $old = $user->only(array_keys($data));

        if (isset($data['role'])) {
            $data['role'] = UserRole::from($data['role']);

            if ($data['role'] === UserRole::Clerk) {
                $data['pin'] = null;
            }
        }

        $user->update($data);
        $this->audit->record($actor, 'user.updated', $user, $this->scalar($old), $this->scalar($user->only(array_keys($old))));

        return $user;
    }

    public function resetPassword(User $actor, User $user): string
    {
        $password = $this->temporaryPassword();
        $user->forceFill(['password' => $password, 'must_change_password' => true])->save();
        $this->audit->record($actor, 'user.password_reset', $user);

        return $password;
    }

    public function setPin(User $actor, User $user, string $pin): void
    {
        if (! $user->isOwner()) {
            throw new BusinessRuleException('Only Owners have an authorization PIN.');
        }

        $user->forceFill(['pin' => $pin])->save();
        $this->audit->record($actor, 'user.pin_set', $user);
    }

    private function activeOwners(): int
    {
        return User::query()->where('role', UserRole::Owner)->where('is_active', true)->count();
    }

    private function temporaryPassword(): string
    {
        return Str::lower(Str::random(4)).'-'.random_int(1000, 9999).'-'.Str::lower(Str::random(4));
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private function scalar(array $values): array
    {
        return array_map(fn (mixed $value): mixed => $value instanceof \BackedEnum ? $value->value : $value, $values);
    }
}
