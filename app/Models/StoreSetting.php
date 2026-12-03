<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property string $negative_stock_policy
 */
class StoreSetting extends Model
{
    /**
     * @var list<string>
     */
    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_vat_registered' => 'boolean',
            'is_vat_inclusive' => 'boolean',
            'vat_rate' => 'decimal:2',
            'clerk_discount_limit' => 'decimal:2',
            'return_window_days' => 'integer',
        ];
    }
}
