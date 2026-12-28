<?php

namespace App\Services;

use App\Models\Lookups\Permission;
use App\Models\Lookups\Role;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;

/**
 * Managing users and roles never gives more than one has: only permissions and stores of one's own can be
 * handed out, and only people and roles without more than that can be changed. Otherwise a manager could
 * reset the Owner's password or make a role with every permission.
 */
class PrivilegeGuard
{
    /**
     * Employee permissions are left out: a manager who doesn't use the time clock still manages employees.
     *
     * @param  list<string>  $permissions
     */
    public function ensureCanGrant(User $actor, array $permissions): void
    {
        $isEmployeeOnly = fn (string $code): bool => Permission::cached()->get($code)?->group === Permission::GROUP_EMPLOYEE;

        if (array_filter(array_diff($permissions, $actor->permissions()), fn (string $code): bool => ! $isEmployeeOnly($code)) !== []) {
            throw new AuthorizationException('This includes permissions you don’t have yourself. Ask the Owner.');
        }
    }

    /**
     * Counts what the role holds even while it is turned off.
     */
    public function ensureCanManageRole(User $actor, Role $role): void
    {
        $this->ensureCanGrant($actor, array_values($role->permissions()->pluck('code')->map(fn (mixed $code): string => (string) $code)->all()));
    }

    public function ensureCanManage(User $actor, User $user): void
    {
        $this->ensureCanManageRole($actor, $user->roleRecord()->firstOrFail());
    }

    /**
     * @param  list<int>  $before
     * @param  list<int>  $after
     */
    public function ensureCanAssignStores(User $actor, array $before, array $after): void
    {
        $changed = [...array_diff($before, $after), ...array_diff($after, $before)];

        if (array_diff($changed, $actor->accessibleStoreIds()) !== []) {
            throw new AuthorizationException('You can only give or take away stores you work in yourself.');
        }
    }
}
