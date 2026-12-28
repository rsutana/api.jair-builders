<?php

namespace App\Services;

use App\Data\PriceSet;
use App\Exceptions\BusinessRuleException;
use App\Models\Lookups\AdjustmentMode;
use App\Models\Lookups\AdjustmentReason;
use App\Models\Lookups\DocumentType;
use App\Models\PriceChange;
use App\Models\Product;
use App\Models\ProductStock;
use App\Models\Store;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ProductService
{
    public function __construct(
        private DocumentNumberService $numbers,
        private StockAdjustmentService $adjustments,
        private BarcodeService $barcodes,
    ) {}

    /**
     * @param  array<string, mixed>  $data  validated StoreProductRequest data
     */
    public function create(User $user, array $data): Product
    {
        return DB::transaction(function () use ($user, $data): Product {
            $stocks = $data['stocks'] ?? [];
            unset($data['stocks']);

            $product = Product::query()->create([
                ...$data,
                'sku' => strtoupper(trim((string) $data['sku'])),
                'min_price' => $data['min_price'] ?? $data['price'],
            ]);

            $this->barcodes->assign($product);

            PriceChange::query()->create([
                'number' => $this->numbers->next(DocumentType::PRICE_CHANGE),
                'product_id' => $product->id,
                'old_price' => null,
                'new_price' => $product->price,
                'new_min_price' => $product->min_price,
                'user_id' => $user->id,
            ]);

            $this->saveStocks($user, $product, $stocks);

            return $product->refresh();
        });
    }

    /**
     * Save details and, when it differs, the price in one go: a refused price saves nothing.
     *
     * @param  array<string, mixed>  $data  validated UpdateProductRequest data
     */
    public function update(User $user, Product $product, array $data): Product
    {
        $price = (float) ($data['price'] ?? $product->price);
        $minPrice = (float) ($data['min_price'] ?? $product->min_price);
        $stocks = $data['stocks'] ?? [];
        unset($data['price'], $data['min_price'], $data['stocks']);

        return DB::transaction(function () use ($user, $product, $data, $price, $minPrice, $stocks): Product {
            $product->update($data);

            if ($this->isNewPrice($product, $price, $minPrice)) {
                $this->changePrice($user, $product, $price, $minPrice);
            }

            $this->saveStocks($user, $product, $stocks);

            return $product;
        });
    }

    /**
     * Change the normal selling price (and optionally the minimum price), logged as PRC-…. Stores with their own price keep it.
     */
    public function changePrice(User $user, Product $product, float $price, ?float $minPrice = null): PriceChange
    {
        $newMin = $minPrice ?? (float) $product->min_price;

        if ($newMin > $price) {
            throw new BusinessRuleException(
                'The price is below the minimum price. Lower the minimum price too if this is intended.',
                ['min_price' => ['Minimum price can’t be above the selling price.']],
            );
        }

        if (! $this->isNewPrice($product, $price, $newMin)) {
            throw new BusinessRuleException('Nothing changed.', ['price' => ['Enter a different price.']]);
        }

        return DB::transaction(function () use ($user, $product, $price, $newMin): PriceChange {
            $change = PriceChange::query()->create([
                'number' => $this->numbers->next(DocumentType::PRICE_CHANGE),
                'product_id' => $product->id,
                'old_price' => $product->price,
                'new_price' => $price,
                'old_min_price' => $product->min_price,
                'new_min_price' => $newMin,
                'user_id' => $user->id,
            ]);

            $product->update(['price' => $price, 'min_price' => $newMin]);

            return $change;
        });
    }

    /**
     * Levels, opening stock and own prices per store. Only what a row holds is changed; `prices` null goes
     * back to the normal ones.
     *
     * @param  list<array{store_id: int|string, opening_qty?: float|int|string|null, reorder_level?: float|int|string, max_stock?: float|int|string, prices?: array{price: float|int|string, min_price?: float|int|string|null, wholesale_price?: float|int|string|null, wholesale_min_qty?: float|int|string|null}|null}>  $stocks
     */
    private function saveStocks(User $user, Product $product, array $stocks): void
    {
        foreach ($stocks as $row) {
            $store = Store::query()->findOrFail((int) $row['store_id']);
            $stock = ProductStock::query()->where('product_id', $product->id)->where('store_id', $store->id)->lockForUpdate()->firstOrFail();
            $levels = array_map(floatval(...), array_intersect_key($row, array_flip(['reorder_level', 'max_stock'])));
            $stock->update([...$levels, 'is_stocked' => $stock->is_stocked || array_filter($levels) !== []]);

            if (array_key_exists('prices', $row)) {
                $this->changeStorePrices($user, $product, $store, $stock, $row['prices']);
            }

            $opening = (float) ($row['opening_qty'] ?? 0);

            if ($opening > 0) {
                $this->adjustments->adjust($user, $store, $product, AdjustmentMode::DELTA, $opening, AdjustmentReason::OPENING_BALANCE, 'Opening balance');
            }
        }
    }

    /**
     * A store's own prices, or the normal ones again. A different price or minimum is logged as PRC-… for that store.
     *
     * @param  array{price: float|int|string, min_price?: float|int|string|null, wholesale_price?: float|int|string|null, wholesale_min_qty?: float|int|string|null}|null  $prices
     */
    private function changeStorePrices(User $user, Product $product, Store $store, ProductStock $stock, ?array $prices): void
    {
        $old = $stock->prices() ?? $product->normalPrices();
        $own = $prices === null ? null : new PriceSet(
            (float) $prices['price'],
            (float) ($prices['min_price'] ?? $prices['price']),
            isset($prices['wholesale_price']) ? (float) $prices['wholesale_price'] : null,
            isset($prices['wholesale_min_qty']) ? (float) $prices['wholesale_min_qty'] : null,
        );
        $new = $own ?? $product->normalPrices();

        if ($new->minPrice > $new->price) {
            throw new BusinessRuleException("The price in {$store->name} is below its minimum price.", ['stocks' => ['Minimum price can’t be above the selling price.']]);
        }

        $stock->update($own?->toArray() ?? ['price' => null, 'min_price' => null, 'wholesale_price' => null, 'wholesale_min_qty' => null]);

        if (abs($new->price - $old->price) >= 0.005 || abs($new->minPrice - $old->minPrice) >= 0.005) {
            PriceChange::query()->create([
                'number' => $this->numbers->next(DocumentType::PRICE_CHANGE),
                'product_id' => $product->id,
                'store_id' => $store->id,
                'old_price' => $old->price,
                'new_price' => $new->price,
                'old_min_price' => $old->minPrice,
                'new_min_price' => $new->minPrice,
                'user_id' => $user->id,
            ]);
        }
    }

    private function isNewPrice(Product $product, float $price, float $minPrice): bool
    {
        return abs($price - (float) $product->price) >= 0.005 || abs($minPrice - (float) $product->min_price) >= 0.005;
    }
}
