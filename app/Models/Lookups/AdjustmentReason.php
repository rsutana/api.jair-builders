<?php

namespace App\Models\Lookups;

/**
 * Why stock was adjusted.
 */
class AdjustmentReason extends Lookup
{
    public const OPENING_BALANCE = 'opening_balance';

    public const DAMAGED = 'damaged';

    public const COUNT_CORRECTION = 'count_correction';

    public const FOUND_STOCK = 'found_stock';

    public const ALLOWS_CREATE = true;

    protected $table = 'adjustment_reasons';
}
