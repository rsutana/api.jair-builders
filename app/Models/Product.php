<?php

namespace App\Models;

use Database\Factories\ProductFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/**
 * @property string $unit
 */
class Product extends Model
{
    /** @use HasFactory<ProductFactory> */
    use HasFactory;

    /** Value at average cost; negative on hand counts as nothing. */
    public const STOCK_VALUE_SQL = '(CASE WHEN qty_on_hand > 0 THEN qty_on_hand ELSE 0 END) * COALESCE(average_cost, 0)';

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
            'price' => 'decimal:2',
            'wholesale_price' => 'decimal:2',
            'wholesale_min_qty' => 'decimal:3',
            'min_price' => 'decimal:2',
            'average_cost' => 'decimal:4',
            'reorder_level' => 'decimal:3',
            'max_stock' => 'decimal:3',
            'qty_on_hand' => 'decimal:3',
            'qty_reserved' => 'decimal:3',
            'qty_damaged' => 'decimal:3',
            'is_decimal_qty' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Category, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /**
     * @return BelongsTo<Brand, $this>
     */
    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    /**
     * @return BelongsTo<Supplier, $this>
     */
    public function preferredSupplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class, 'preferred_supplier_id');
    }

    /**
     * @return HasMany<PriceChange, $this>
     */
    public function priceChanges(): HasMany
    {
        return $this->hasMany(PriceChange::class);
    }

    /**
     * @return HasMany<StockMovement, $this>
     */
    public function stockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    /**
     * @return HasMany<PurchaseOrderLine, $this>
     */
    public function purchaseOrderLines(): HasMany
    {
        return $this->hasMany(PurchaseOrderLine::class);
    }

    public function availableQty(): float
    {
        return round((float) $this->qty_on_hand - (float) $this->qty_reserved, 3);
    }

    public function isLowStock(): bool
    {
        $available = $this->availableQty();

        return $available > 0 && $available < (float) $this->reorder_level;
    }

    public function isOutOfStock(): bool
    {
        return $this->availableQty() <= 0;
    }

    public function stockStatus(): string
    {
        return match (true) {
            $this->average_cost === null => 'new',
            $this->isOutOfStock() => 'out',
            $this->isLowStock() => 'low',
            default => 'in_stock',
        };
    }

    /**
     * @param  Builder<Product>  $query
     */
    public function scopeSearch(Builder $query, ?string $term): void
    {
        $term = trim((string) $term);

        if ($term === '') {
            return;
        }

        $query->where(function (Builder $inner) use ($term): void {
            $inner->where('name', 'like', "%{$term}%")
                ->orWhere('sku', 'like', "%{$term}%")
                ->orWhere('barcode', $term)
                ->orWhereHas('brand', fn (Builder $brand) => $brand->where('name', 'like', "%{$term}%"));
        });
    }

    /**
     * Ties go by name, then id, so a product never moves between pages.
     *
     * @param  Builder<Product>  $query
     * @param  'asc'|'desc'  $direction
     */
    public function scopeSorted(Builder $query, string $column, string $direction = 'asc'): void
    {
        $query->orderBy($column === 'stock_value' ? DB::raw(self::STOCK_VALUE_SQL) : $column, $direction)
            ->when($column !== 'name', fn (Builder $inner) => $inner->orderBy('name'))
            ->orderBy('id');
    }

    /**
     * Available (on hand minus reserved) below the reorder level but above zero.
     *
     * @param  Builder<Product>  $query
     */
    public function scopeLowStock(Builder $query): void
    {
        $query->whereNotNull('average_cost')
            ->whereRaw('(qty_on_hand - qty_reserved) > 0')
            ->whereRaw('(qty_on_hand - qty_reserved) < reorder_level');
    }

    /**
     * @param  Builder<Product>  $query
     */
    public function scopeOutOfStock(Builder $query): void
    {
        $query->whereNotNull('average_cost')->whereRaw('(qty_on_hand - qty_reserved) <= 0');
    }

    /**
     * @param  Builder<Product>  $query
     */
    public function scopeWithoutCost(Builder $query): void
    {
        $query->whereNull('average_cost');
    }
}
