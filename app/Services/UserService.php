<?php

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use App\Models\Lookups\Role;
use App\Models\Store;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class UserService
{
    public function __construct(private AuditService $audit, private PrivilegeGuard $guard) {}

    /**
     * Create an account with a temporary password the Owner shares in person. Roles that sign in with
     * a mobile number and PIN get no password; without `login_pin` they are on record but can't sign in.
     *
     * @param  array{name: string, username: string|null, email: string|null, mobile: string|null, role: string, pin: string|null, login_pin: string|null, emergency_contact_name: string|null, emergency_contact_mobile: string|null, notes: string|null, store_ids: list<int>}  $data
     * @return array{user: User, temporary_password: string|null}
     */
    public function create(User $actor, array $data): array
    {
        $this->guard->ensureCanGrant($actor, Role::permissionsFor($data['role']));
        $this->guard->ensureCanAssignStores($actor, [], $data['store_ids']);

        $isAppLogin = Role::usesAppLogin($data['role']);
        $password = $isAppLogin ? $this->unknownPassword() : $this->temporaryPassword();
        $user = User::query()->create([
            'name' => $data['name'],
            'username' => $data['username'] ? Str::lower($data['username']) : null,
            'email' => $data['email'] ? Str::lower($data['email']) : null,
            'mobile' => $data['mobile'],
            'emergency_contact_name' => $data['emergency_contact_name'],
            'emergency_contact_mobile' => $data['emergency_contact_mobile'],
            'notes' => $data['notes'],
            'login_pin' => $isAppLogin ? $data['login_pin'] : null,
            'role' => $data['role'],
            'pin' => in_array('authorize-overrides', Role::permissionsFor($data['role']), true) ? $data['pin'] : null,
            'password' => $password,
            'must_change_password' => true,
        ]);
        $user->stores()->sync($data['store_ids']);
        $this->audit->record($actor, 'user.created', $user, [], array_filter([
            'username' => $user->username, 'mobile' => $user->mobile, 'role' => $user->role, 'stores' => $this->storeCodes($user),
        ]));

        return ['user' => $user, 'temporary_password' => $isAppLogin ? null : $password];
    }

    /**
     * `login_pin` present: a new temporary PIN, or null to take the app login away. `store_ids` present: the stores they work in.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(User $actor, User $user, array $data): User
    {
        $this->guard->ensureCanManage($actor, $user);

        if (isset($data['role'])) {
            $this->guard->ensureCanGrant($actor, Role::permissionsFor((string) $data['role']));
        }

        if (isset($data['store_ids'])) {
            $this->guard->ensureCanAssignStores($actor, $this->storeIds($user), array_map(intval(...), array_values((array) $data['store_ids'])));
        }

        if (isset($data['role']) && Role::usesAppLogin((string) $data['role']) !== $user->signsInWithPin()) {
            throw new BusinessRuleException('Employees sign in with a PIN, other roles with a password, so the role can’t change between them. Add a new user instead.', ['role' => ['Not possible for this user.']]);
        }

        $changesLoginPin = array_key_exists('login_pin', $data) && $user->signsInWithPin();
        $loginPin = $data['login_pin'] ?? null;
        $storeIds = $data['store_ids'] ?? null;
        unset($data['login_pin'], $data['store_ids']);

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

        DB::transaction(function () use ($actor, $user, $data, $old, $changesLoginPin, $loginPin, $storeIds): void {
            if ($data !== []) {
                $user->update($data);
                $this->audit->record($actor, 'user.updated', $user, $this->scalar($old), $this->scalar($user->only(array_keys($old))));
            }

            if ($storeIds !== null) {
                $before = $this->storeCodes($user);
                $user->stores()->sync($storeIds);
                $after = $this->storeCodes($user);

                if ($before !== $after) {
                    $this->audit->record($actor, 'user.stores_changed', $user, ['stores' => $before], ['stores' => $after]);
                }
            }

            if ($changesLoginPin) {
                $this->changeLoginPin($actor, $user, $loginPin);
            }
        });

        return $user;
    }

    /**
     * The new password nobody knows ends every open session of the user: Sanctum compares its hash on each request.
     */
    private function changeLoginPin(User $actor, User $user, ?string $pin): void
    {
        if ($pin === null && $user->login_pin === null) {
            return;
        }

        $user->forceFill(['login_pin' => $pin, 'must_change_password' => $pin !== null, 'password' => $this->unknownPassword()])->save();
        $this->audit->record($actor, $pin === null ? 'user.app_login_removed' : 'user.login_pin_set', $user);
    }

    public function resetPassword(User $actor, User $user): string
    {
        $this->guard->ensureCanManage($actor, $user);

        if ($user->signsInWithPin()) {
            throw new BusinessRuleException("{$user->name} signs in with a PIN. Edit the user to give a new one.");
        }

        $password = $this->temporaryPassword();
        $user->forceFill(['password' => $password, 'must_change_password' => true])->save();
        $this->audit->record($actor, 'user.password_reset', $user);

        return $password;
    }

    public function setPin(User $actor, User $user, string $pin): void
    {
        $this->guard->ensureCanManage($actor, $user);

        if (! $user->canAuthorizeOverrides()) {
            throw new BusinessRuleException('Only users who can approve overrides have a PIN.');
        }

        $user->forceFill(['pin' => $pin])->save();
        $this->audit->record($actor, 'user.pin_set', $user);
    }

    /**
     * @return list<int>
     */
    private function storeIds(User $user): array
    {
        return array_values($user->stores()->pluck('stores.id')->map(fn (mixed $id): int => (int) $id)->all());
    }

    /**
     * @return list<string>
     */
    private function storeCodes(User $user): array
    {
        return array_values($user->stores()->orderBy('stores.id')->get()->map(fn (Store $store): string => $store->code)->all());
    }

    private function activeAdmins(): int
    {
        return User::query()->where('is_active', true)->get()->filter(fn (User $user): bool => $user->hasPermission('manage-users'))->count();
    }

    /**
     * Fills the required column for people who never use a password.
     */
    private function unknownPassword(): string
    {
        return Str::random(64);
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
