<?php

namespace App\Models\Lookups;

/**
 * Abilities the code checks (gates). Rows describe them for the role editor; new rows have no effect without code.
 *
 * @property string $group
 */
class Permission extends Lookup
{
    protected $table = 'permissions';
}
