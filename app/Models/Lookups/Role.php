<?php

namespace App\Models\Lookups;

use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * User roles. Each role holds a set of permissions the Owner can edit; the owner role is
 * a system row and always keeps every permission.
 *
 * @property bool $is_app_login Signs in with a mobile number and PIN instead of a username and password
 * @property-read Collection<int, Permission> $permissions
 */
class Role extends Lookup
{
    public const OWNER = 'owner';

    public const CLERK = 'clerk';

    public const EMPLOYEE = 'employee';

    public const ALLOWS_CREATE = true;

    protected $table = 'roles';

    /**
     * @return array<string, string>
     */
    protected function extraCasts(): array
    {
        return ['is_app_login' => 'boolean'];
    }

    public static function usesAppLogin(string $code): bool
    {
        return static::cached()->get($code)->is_app_login ?? false;
    }

    /**
     * @return BelongsToMany<Permission, $this>
     */
    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class, 'role_permissions', 'role_code', 'permission_code', 'code', 'code');
    }

    /**
     * @return HasMany<User, $this>
     */
    public function users(): HasMany
    {
        return $this->hasMany(User::class, 'role', 'code');
    }

    /**
     * Permission codes for a role, cached per request with the role rows.
     *
     * @return list<string>
     */
    public static function permissionsFor(string $code): array
    {
        $role = static::cached()->get($code);

        if ($role === null || ! $role->is_active) {
            return [];
        }

        if (! $role->relationLoaded('permissions')) {
            $role->load('permissions');
        }

        return array_values($role->permissions->map(fn (Permission $permission): string => $permission->code)->all());
    }
}
