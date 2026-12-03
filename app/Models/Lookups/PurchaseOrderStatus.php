<?php

namespace App\Models\Lookups;

/**
 * Purchase order lifecycle. `is_receivable`: goods can be received against it. Transitions are fixed in PurchaseOrderService.
 *
 * @property bool $is_receivable
 */
class PurchaseOrderStatus extends Lookup
{
    public const DRAFT = 'draft';

    public const ORDERED = 'ordered';

    public const PARTIALLY_RECEIVED = 'partially_received';

    public const RECEIVED = 'received';

    public const CANCELLED = 'cancelled';

    protected $table = 'purchase_order_statuses';

    /**
     * @return array<string, string>
     */
    protected function extraCasts(): array
    {
        return [
            'is_receivable' => 'boolean',
        ];
    }

    /**
     * @return list<string>
     */
    public static function receivableCodes(): array
    {
        return array_values(static::cached()->filter(fn (self $row): bool => $row->is_receivable)->keys()->all());
    }
}
