<?php

namespace App\Models;

use App\Data\PriceSet;
use App\Models\Concerns\BelongsToStore;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What one store has of one product, its levels and, when it has them, its own prices.
 * Quantities change only through StockService.
 *
 * @property int $product_id
 * @property string $qty_on_hand
 * @property string $qty_reserved
 * @property string $qty_damaged
 * @property string $reorder_level
 * @property string $max_stock
 * @property bool $is_stocked The store has, had or plans to have it; false means "Not stocked here"
 */
class ProductStock extends Model
{
    use BelongsToStore;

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
            'qty_on_hand' => 'decimal:3',
            'qty_reserved' => 'decimal:3',
            'qty_damaged' => 'decimal:3',
            'reorder_level' => 'decimal:3',
            'max_stock' => 'decimal:3',
            'is_stocked' => 'boolean',
            'price' => 'decimal:2',
            'min_price' => 'decimal:2',
            'wholesale_price' => 'decimal:2',
            'wholesale_min_qty' => 'decimal:3',
        ];
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function availableQty(): float
    {
        return round((float) $this->qty_on_hand - (float) $this->qty_reserved, 3);
    }

    public function isLow(): bool
    {
        return $this->is_stocked && $this->availableQty() > 0 && $this->availableQty() < (float) $this->reorder_level;
    }

    public function isOut(): bool
    {
        return $this->is_stocked && $this->availableQty() <= 0;
    }

    /**
     * The store's own prices, or null when it sells at the normal ones.
     */
    public function prices(): ?PriceSet
    {
        return $this->price === null ? null : new PriceSet(
            (float) $this->price,
            (float) ($this->min_price ?? $this->price),
            $this->wholesale_price !== null ? (float) $this->wholesale_price : null,
            $this->wholesale_min_qty !== null ? (float) $this->wholesale_min_qty : null,
            isStorePrice: true,
        );
    }
}
