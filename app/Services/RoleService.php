<?php

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use App\Models\Lookups\Permission;
use App\Models\Lookups\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class RoleService
{
    public function __construct(
        private AuditService $audit,
        private LookupRegistry $registry,
        private PrivilegeGuard $guard,
    ) {}

    /**
     * @param  array{code?: string|null, name: string, description?: string|null, permissions: list<string>}  $data
     */
    public function create(User $actor, array $data): Role
    {
        $this->guard->ensureCanGrant($actor, $data['permissions']);

        $code = Str::slug((string) ($data['code'] ?? $data['name']), '_');

        if (Role::query()->whereKey($code)->exists()) {
            throw new BusinessRuleException("A role “{$code}” already exists.", ['code' => ['Already used.']]);
        }

        return DB::transaction(function () use ($actor, $data, $code): Role {
            $role = Role::query()->create([
                'code' => $code,
                'name' => $data['name'],
                'description' => $data['description'] ?? null,
                'sort_order' => (int) Role::query()->max('sort_order') + 1,
                'is_system' => false,
            ]);
            $role->permissions()->sync($data['permissions']);
            $this->registry->forget(Role::class);
            $this->audit->record($actor, 'role.created', $role, [], ['code' => $code, 'permissions' => $data['permissions']]);

            return $role;
        });
    }

    /**
     * @param  array{name?: string, description?: string|null, is_active?: bool, permissions?: list<string>}  $data
     */
    public function update(User $actor, Role $role, array $data): Role
    {
        $this->guard->ensureCanManageRole($actor, $role);
        $this->guard->ensureCanGrant($actor, $data['permissions'] ?? []);

        if ($role->code === Role::OWNER && (isset($data['permissions']) || ($data['is_active'] ?? true) === false)) {
            throw new BusinessRuleException('The Owner role always has every permission and stays active.');
        }

        if (isset($data['permissions']) && $role->is_app_login) {
            $this->guardAppLoginPermissions($role, $data['permissions']);
        }

        if (isset($data['permissions']) && ! in_array('manage-users', $data['permissions'], true)) {
            $this->guardLastAdmin($role);
        }

        if (($data['is_active'] ?? true) === false) {
            $this->guardLastAdmin($role);
        }

        return DB::transaction(function () use ($actor, $role, $data): Role {
            $old = ['permissions' => Role::permissionsFor($role->code), ...$role->only(array_keys($data))];
            $role->update(array_intersect_key($data, array_flip(['name', 'description', 'is_active'])));

            if (isset($data['permissions'])) {
                $role->permissions()->sync($data['permissions']);
            }

            $this->registry->forget(Role::class);
            $this->audit->record($actor, 'role.updated', $role, $old, $data);

            return $role;
        });
    }

    public function delete(User $actor, Role $role): void
    {
        $this->guard->ensureCanManageRole($actor, $role);

        if ($role->is_system) {
            throw new BusinessRuleException("“{$role->name}” is a system role and can’t be deleted.");
        }

        if (User::query()->where('role', $role->code)->exists()) {
            throw new BusinessRuleException("Users still have the role “{$role->name}”. Move them to another role first.");
        }

        $role->delete();
        $this->audit->record($actor, 'role.deleted', null, ['code' => $role->code, 'name' => $role->name]);
    }

    /**
     * A 6-digit PIN is too weak to open the counter or the back office.
     *
     * @param  list<string>  $permissions
     */
    private function guardAppLoginPermissions(Role $role, array $permissions): void
    {
        $allowed = Permission::cached()->filter(fn (Permission $permission): bool => $permission->group === Permission::GROUP_EMPLOYEE)->keys()->all();

        if (array_diff($permissions, $allowed) !== []) {
            throw new BusinessRuleException("“{$role->name}” signs in with a PIN, so it can only have Employee permissions. Use a role with a password for anything else.");
        }
    }

    /**
     * Someone active must still be able to manage users after this change.
     */
    private function guardLastAdmin(Role $role): void
    {
        $others = User::query()->where('is_active', true)->where('role', '!=', $role->code)->get()
            ->filter(fn (User $user): bool => $user->hasPermission('manage-users'))->count();

        if ($others === 0) {
            throw new BusinessRuleException('No other active user could manage users after this change.');
        }
    }
}
