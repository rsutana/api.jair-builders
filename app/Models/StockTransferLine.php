<?php

namespace App\Models;

use App\Models\Lookups\TransferStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $product_id
 */
class StockTransferLine extends Model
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
            'qty_sent' => 'decimal:3',
            'qty_received' => 'decimal:3',
            'qty_damaged' => 'decimal:3',
            'unit_cost' => 'decimal:4',
        ];
    }

    /**
     * @return BelongsTo<StockTransfer, $this>
     */
    public function transfer(): BelongsTo
    {
        return $this->belongsTo(StockTransfer::class, 'stock_transfer_id');
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * Sent but neither received nor cancelled: in no store, still the company's.
     *
     * @param  Builder<StockTransferLine>  $query
     */
    public function scopeInTransit(Builder $query): void
    {
        $query->whereHas('transfer', fn (Builder $transfer) => $transfer->where('status', TransferStatus::IN_TRANSIT));
    }

    /**
     * The lines `missingQty()` is more than nothing for.
     *
     * @param  Builder<StockTransferLine>  $query
     */
    public function scopeMissing(Builder $query): void
    {
        $query->whereRaw('ROUND(qty_sent - qty_received - qty_damaged, 3) > 0');
    }

    /**
     * Sent but not found at the other store. Only means something once received.
     */
    public function missingQty(): float
    {
        return max(0.0, round((float) $this->qty_sent - (float) $this->qty_received - (float) $this->qty_damaged, 3));
    }
}
