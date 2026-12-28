<?php

namespace App\Models;

use App\Data\PriceSet;
use App\Data\ProductMatches;
use App\Services\ProductSearch;
use Database\Factories\ProductFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The shared product. Quantities and levels are per store (ProductStock): the ones below are there only after
 * `withStockIn()` or `loadStock()`, added up over the stores asked for.
 *
 * @property string $unit
 * @property string|null $qty_on_hand
 * @property string|null $qty_reserved
 * @property string|null $qty_damaged
 * @property string|null $reorder_level
 * @property string|null $max_stock
 * @property float|string|null $qty_valued On hand without the stores below zero
 * @property int|null $stocked_stores
 * @property int|null $low_stores
 * @property int|null $out_stores
 * @property int|null $priced_stores Stores with their own price
 */
class Product extends Model
{
    /** @use HasFactory<ProductFactory> */
    use HasFactory;

    /** Value at average cost; negative on hand counts as nothing. Needs `withStockIn()`. */
    public const STOCK_VALUE_SQL = 'COALESCE(qty_valued, 0) * COALESCE(average_cost, 0)';

    /** What the stock level filters mean, for the filters and their counts. Needs `withStockIn()`. */
    public const LEVEL_SQL = [
        'low' => 'average_cost IS NOT NULL AND low_stores > 0',
        'out' => 'average_cost IS NOT NULL AND out_stores > 0',
        'nocost' => 'average_cost IS NULL',
        'damaged' => 'qty_damaged > 0',
    ];

    private const MAX_RANKED = 100;

    /** Added up when several stores are asked for. */
    private const SUMMED_COLUMNS = ['qty_on_hand', 'qty_reserved', 'qty_damaged', 'reorder_level', 'max_stock'];

    private const STOCK_COLUMNS = [
        ...self::SUMMED_COLUMNS, 'qty_valued', 'stocked_stores', 'low_stores', 'out_stores',
        'priced_stores', 'store_price', 'store_min_price', 'store_wholesale_price', 'store_wholesale_min_qty',
    ];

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

    protected static function booted(): void
    {
        // Every product has a stock row in every store. With a single store there is no "Not stocked here".
        static::created(function (Product $product): void {
            $storeIds = Store::query()->pluck('id');
            DB::table('product_stocks')->insert($storeIds->map(fn (int $storeId): array => [
                'product_id' => $product->id,
                'store_id' => $storeId,
                'is_stocked' => $storeIds->count() === 1,
                'created_at' => now(),
                'updated_at' => now(),
            ])->all());
        });
    }

    /**
     * @return HasMany<ProductStock, $this>
     */
    public function stocks(): HasMany
    {
        return $this->hasMany(ProductStock::class);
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

    /**
     * Put the stock of these stores on products that are already loaded, with the same result as `withStockIn()`.
     *
     * @param  iterable<int, Product|null>  $products
     * @param  list<int>  $storeIds
     */
    public static function loadStock(iterable $products, array $storeIds): void
    {
        $products = Collection::make($products)->filter();
        $rows = ProductStock::query()->inStores($storeIds)->whereIn('product_id', $products->pluck('id')->unique())->get()->groupBy('product_id');

        foreach ($products as $product) {
            $product->useStock($rows->get($product->id) ?? new Collection);
        }
    }

    /**
     * @param  Collection<int, ProductStock>  $rows  of this product, one per store
     */
    public function useStock(Collection $rows): static
    {
        $sum = fn (string $column): string => number_format((float) $rows->sum(fn (ProductStock $row): float => (float) $row->getAttribute($column)), 3, '.', '');
        $prices = $rows->count() === 1 ? $rows->first()?->prices() : null;

        return $this->setRawAttributes([
            ...$this->getAttributes(),
            ...array_map($sum, array_combine(self::SUMMED_COLUMNS, self::SUMMED_COLUMNS)),
            'qty_valued' => $rows->sum(fn (ProductStock $row): float => max(0.0, (float) $row->qty_on_hand)),
            'stocked_stores' => $rows->filter(fn (ProductStock $row): bool => $row->is_stocked)->count(),
            'low_stores' => $rows->filter(fn (ProductStock $row): bool => $row->isLow())->count(),
            'out_stores' => $rows->filter(fn (ProductStock $row): bool => $row->isOut())->count(),
            'priced_stores' => $rows->whereNotNull('price')->count(),
            'store_price' => $prices?->price,
            'store_min_price' => $prices?->minPrice,
            'store_wholesale_price' => $prices?->wholesalePrice,
            'store_wholesale_min_qty' => $prices?->wholesaleMinQty,
        ])->syncOriginalAttributes(self::STOCK_COLUMNS);
    }

    /**
     * Per unit, at what the asked store charges. Null until something was received.
     */
    public function grossProfit(): ?float
    {
        return $this->average_cost !== null ? round($this->prices()->price - (float) $this->average_cost, 2) : null;
    }

    public function marginPct(): ?float
    {
        $profit = $this->grossProfit();
        $price = $this->prices()->price;

        return $profit !== null && $price > 0 ? round($profit / $price * 100, 1) : null;
    }

    /**
     * At average cost; negative on hand counts as nothing.
     */
    public function stockValue(): float
    {
        return round((float) $this->qty_valued * (float) $this->average_cost, 2);
    }

    public function hasStockLoaded(): bool
    {
        return array_key_exists('qty_on_hand', $this->getAttributes());
    }

    public function availableQty(): float
    {
        return round((float) $this->qty_on_hand - (float) $this->qty_reserved, 3);
    }

    /**
     * Low in at least one of the stores asked for.
     */
    public function isLowStock(): bool
    {
        return (int) $this->low_stores > 0;
    }

    /**
     * Out in at least one of the stores asked for.
     */
    public function isOutOfStock(): bool
    {
        return (int) $this->out_stores > 0;
    }

    public function stockStatus(): string
    {
        return match (true) {
            $this->average_cost === null => 'new',
            (int) $this->stocked_stores === 0 => 'not_stocked',
            $this->availableQty() <= 0 => 'out',
            $this->isLowStock() || $this->isOutOfStock() => 'low',
            default => 'in_stock',
        };
    }

    /**
     * What it sells at: the store's own prices when the stock of a single store with its own is loaded.
     */
    public function prices(): PriceSet
    {
        $storePrice = $this->getAttributes()['store_price'] ?? null;

        if ($storePrice === null) {
            return $this->normalPrices();
        }

        [$min, $wholesale, $wholesaleQty] = array_map(
            fn (string $column): ?float => isset($this->getAttributes()[$column]) ? (float) $this->getAttributes()[$column] : null,
            ['store_min_price', 'store_wholesale_price', 'store_wholesale_min_qty'],
        );

        return new PriceSet((float) $storePrice, $min ?? (float) $storePrice, $wholesale, $wholesaleQty, isStorePrice: true);
    }

    public function normalPrices(): PriceSet
    {
        return new PriceSet(
            (float) $this->price,
            (float) $this->min_price,
            $this->wholesale_price !== null ? (float) $this->wholesale_price : null,
            $this->wholesale_min_qty !== null ? (float) $this->wholesale_min_qty : null,
        );
    }

    /**
     * Add the stock of these stores, summed, under the names a single store's stock has, so lists can
     * filter and sort by it. A store's own prices only come along when one store is asked for.
     *
     * @param  Builder<Product>  $query
     * @param  list<int>  $storeIds
     */
    public function scopeWithStockIn(Builder $query, array $storeIds): void
    {
        $sums = array_map(fn (string $column): string => "SUM({$column}) as {$column}", self::SUMMED_COLUMNS);
        $prices = array_map(
            fn (string $column): string => (count($storeIds) === 1 ? "MAX({$column})" : 'NULL')." as store_{$column}",
            ['price', 'min_price', 'wholesale_price', 'wholesale_min_qty'],
        );
        $available = '(qty_on_hand - qty_reserved)';

        $stock = ProductStock::query()->inStores($storeIds)->groupBy('product_id')->selectRaw(implode(', ', [
            'product_id',
            ...$sums,
            ...$prices,
            'SUM(CASE WHEN qty_on_hand > 0 THEN qty_on_hand ELSE 0 END) as qty_valued',
            'SUM(CASE WHEN is_stocked = 1 THEN 1 ELSE 0 END) as stocked_stores',
            "SUM(CASE WHEN is_stocked = 1 AND {$available} > 0 AND {$available} < reorder_level THEN 1 ELSE 0 END) as low_stores",
            "SUM(CASE WHEN is_stocked = 1 AND {$available} <= 0 THEN 1 ELSE 0 END) as out_stores",
            'COUNT(price) as priced_stores',
        ]))->toBase();

        $query->leftJoinSub($stock, 'stock', 'stock.product_id', '=', 'products.id')
            ->select('products.*')
            ->addSelect(array_map(fn (string $column): string => "stock.{$column}", self::STOCK_COLUMNS));
    }

    /**
     * By name, SKU, brand or barcode, in any word order and with close spellings (`ProductSearch`).
     *
     * @param  Builder<Product>  $query
     */
    public function scopeSearch(Builder $query, ?string $term): void
    {
        if (trim((string) $term) !== '') {
            $query->whereIn('products.id', app(ProductSearch::class)->find((string) $term)->ids);
        }
    }

    /**
     * Best match first. Only the first ones are put in order: nobody pages that far through a preview.
     *
     * @param  Builder<Product>  $query
     */
    public function scopeByRelevance(Builder $query, ProductMatches $matches): void
    {
        $places = [];

        foreach (array_slice($matches->ids, 0, self::MAX_RANKED) as $place => $id) {
            array_push($places, $id, $place);
        }

        $query->when($places !== [], fn (Builder $inner) => $inner->orderByRaw(
            'CASE products.id'.str_repeat(' WHEN ? THEN ?', intdiv(count($places), 2)).' ELSE ? END',
            [...$places, self::MAX_RANKED],
        ))
            ->sorted('name');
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
     * Available (on hand minus reserved) below the reorder level but above zero, in at least one store.
     *
     * @param  Builder<Product>  $query
     */
    public function scopeLowStock(Builder $query): void
    {
        $query->whereRaw(self::LEVEL_SQL['low']);
    }

    /**
     * @param  Builder<Product>  $query
     */
    public function scopeOutOfStock(Builder $query): void
    {
        $query->whereRaw(self::LEVEL_SQL['out']);
    }

    /**
     * @param  Builder<Product>  $query
     */
    public function scopeWithoutCost(Builder $query): void
    {
        $query->whereRaw(self::LEVEL_SQL['nocost']);
    }

    /**
     * @param  Builder<Product>  $query
     */
    public function scopeDamaged(Builder $query): void
    {
        $query->whereRaw(self::LEVEL_SQL['damaged']);
    }
}
