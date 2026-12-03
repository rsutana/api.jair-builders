<?php

namespace App\Models;

use App\Enums\NegativeStockPolicy;
use Illuminate\Database\Eloquent\Model;

/**
 * @property NegativeStockPolicy $negative_stock_policy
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
            'negative_stock_policy' => NegativeStockPolicy::class,
            'return_window_days' => 'integer',
            'is_pin_required_discount' => 'boolean',
            'is_pin_required_below_min_price' => 'boolean',
            'is_pin_required_over_stock' => 'boolean',
            'is_pin_required_void' => 'boolean',
            'is_pin_required_refund' => 'boolean',
            'is_pin_required_late_return' => 'boolean',
        ];
    }
}
