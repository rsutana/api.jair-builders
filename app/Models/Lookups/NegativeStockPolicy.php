<?php

namespace App\Models\Lookups;

/**
 * What happens when a sale needs more than is in stock. `allows_override`: the Owner can approve it.
 *
 * @property bool $allows_override
 */
class NegativeStockPolicy extends Lookup
{
    public const OVERRIDE = 'override';

    public const BLOCK = 'block';

    protected $table = 'negative_stock_policies';

    /**
     * @return array<string, string>
     */
    protected function extraCasts(): array
    {
        return [
            'allows_override' => 'boolean',
        ];
    }
}
