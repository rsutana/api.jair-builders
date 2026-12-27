<?php

namespace App\Models\Lookups;

/**
 * Abilities the code checks (gates). Rows describe them for the role editor; new rows have no effect without code.
 *
 * @property string $group
 */
class Permission extends Lookup
{
    /**
     * The only group a role that signs in with a PIN may hold.
     */
    public const GROUP_EMPLOYEE = 'Employee';

    protected $table = 'permissions';
}
