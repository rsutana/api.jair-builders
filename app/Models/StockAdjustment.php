<?php

namespace App\Models;

use App\Enums\AdjustmentMode;
use App\Enums\AdjustmentReason;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property AdjustmentMode $mode
 * @property AdjustmentReason $reason
 */
class StockAdjustment extends Model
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
            'mode' => AdjustmentMode::class,
            'reason' => AdjustmentReason::class,
            'counted_qty' => 'decimal:3',
            'qty_before' => 'decimal:3',
            'qty_change' => 'decimal:3',
            'qty_after' => 'decimal:3',
        ];
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
