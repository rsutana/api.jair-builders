<?php

namespace App\Models\Lookups;

/**
 * How an adjustment quantity is read: the counted total, or a ± change.
 */
class AdjustmentMode extends Lookup
{
    public const COUNT = 'count';

    public const DELTA = 'delta';

    protected $table = 'adjustment_modes';
}
