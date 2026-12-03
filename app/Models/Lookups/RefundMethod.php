<?php

namespace App\Models\Lookups;

/**
 * How a return is refunded. `behavior`: cash, original (same way it was paid) or credit (reduces a charge balance).
 *
 * @property string $behavior
 */
class RefundMethod extends Lookup
{
    public const CASH = 'cash';

    public const ORIGINAL = 'original';

    public const CREDIT = 'credit';

    public const BEHAVIOR_CASH = 'cash';

    public const BEHAVIOR_ORIGINAL = 'original';

    public const BEHAVIOR_CREDIT = 'credit';

    public const ALLOWS_CREATE = true;

    public const EXTRA_FIELDS = [
        'behavior' => ['in:cash,original'],
    ];

    public const SYSTEM_LOCKED_FIELDS = ['behavior'];

    protected $table = 'refund_methods';
}
