<?php

namespace App\Models\Lookups;

/**
 * Sale lifecycle: completed or voided.
 */
class SaleStatus extends Lookup
{
    public const COMPLETED = 'completed';

    public const VOIDED = 'voided';

    protected $table = 'sale_statuses';
}
