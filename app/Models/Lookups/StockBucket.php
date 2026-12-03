<?php

namespace App\Models\Lookups;

/**
 * Where stock sits: sellable (qty_on_hand) or damaged (qty_damaged).
 *
 * @property bool $is_sellable
 */
class StockBucket extends Lookup
{
    public const SELLABLE = 'sellable';

    public const DAMAGED = 'damaged';

    protected $table = 'stock_buckets';

    /**
     * @return array<string, string>
     */
    protected function extraCasts(): array
    {
        return [
            'is_sellable' => 'boolean',
        ];
    }

    /**
     * The product column this bucket counts in.
     */
    public static function quantityColumn(string $code): string
    {
        return static::option($code)->is_sellable ? 'qty_on_hand' : 'qty_damaged';
    }
}
