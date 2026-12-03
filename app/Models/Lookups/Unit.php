<?php

namespace App\Models\Lookups;

/**
 * Sell units (bag, meter, kilo …). `allows_decimal` is the default for new products sold in fractions.
 *
 * @property bool $allows_decimal
 */
class Unit extends Lookup
{
    public const ALLOWS_CREATE = true;

    public const EXTRA_FIELDS = [
        'allows_decimal' => ['boolean'],
    ];

    protected $table = 'units';

    /**
     * @return array<string, string>
     */
    protected function extraCasts(): array
    {
        return [
            'allows_decimal' => 'boolean',
        ];
    }
}
