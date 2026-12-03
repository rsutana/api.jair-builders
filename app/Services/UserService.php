<?php

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use App\Models\Lookups\Role;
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
            'role' => $data['role'],
            'pin' => in_array('authorize-overrides', Role::permissionsFor($data['role']), true) ? $data['pin'] : null,
            'password' => $password,
            'must_change_password' => true,
        ]);
        $this->audit->record($actor, 'user.created', $user, [], ['username' => $user->username, 'role' => $user->role]);

        return ['user' => $user, 'temporary_password' => $password];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(User $actor, User $user, array $data): User
    {
        $becomesInactive = array_key_exists('is_active', $data) && ! $data['is_active'];
        $losesAdmin = array_key_exists('role', $data) && ! in_array('manage-users', Role::permissionsFor((string) $data['role']), true);

        if ($user->hasPermission('manage-users') && $user->is_active && ($becomesInactive || $losesAdmin) && $this->activeAdmins() <= 1) {
            throw new BusinessRuleException('At least one active user who can manage users is required. Add another first.');
        }

        if ($becomesInactive && $actor->is($user)) {
            throw new BusinessRuleException('You can’t deactivate your own account.');
        }

        $old = $user->only(array_keys($data));

        if (isset($data['role']) && ! in_array('authorize-overrides', Role::permissionsFor((string) $data['role']), true)) {
            $data['pin'] = null;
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
        if (! $user->canAuthorizeOverrides()) {
            throw new BusinessRuleException('Only users who can approve overrides have a PIN.');
        }

        $user->forceFill(['pin' => $pin])->save();
        $this->audit->record($actor, 'user.pin_set', $user);
    }

    private function activeAdmins(): int
    {
        return User::query()->where('is_active', true)->get()->filter(fn (User $user): bool => $user->hasPermission('manage-users'))->count();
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
        return $values;
    }
}
