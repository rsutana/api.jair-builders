<?php

namespace App\Http\Resources;

use App\Models\Product;
use App\Models\ProductStock;
use App\Services\CurrentStore;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Product
 */
class ProductResource extends JsonResource
{
    /**
     * `price`, `min_price` and wholesale are always the normal ones, the ones a form edits; `selling` is what the
     * chosen store asks. Quantities are those of the stores asked for, `stores` has them one by one.
     * Cost, margin and stock value are Owner-only: clerks never receive them.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $selling = $this->resource->prices();
        $price = $selling->price;
        $cost = $this->average_cost !== null ? (float) $this->average_cost : null;
        $profit = $cost !== null ? round($price - $cost, 2) : null;

        $data = [
            'id' => $this->id,
            'sku' => $this->sku,
            'name' => $this->name,
            'category' => $this->whenLoaded('category', fn (): CategoryResource => new CategoryResource($this->category)),
            'category_id' => $this->category_id,
            'brand' => $this->whenLoaded('brand', fn (): ?array => $this->brand ? ['id' => $this->brand->id, 'name' => $this->brand->name] : null),
            'brand_id' => $this->brand_id,
            'preferred_supplier' => $this->whenLoaded('preferredSupplier', fn (): ?array => $this->preferredSupplier ? ['id' => $this->preferredSupplier->id, 'name' => $this->preferredSupplier->name] : null),
            'preferred_supplier_id' => $this->preferred_supplier_id,
            'unit' => $this->unit,
            'barcode' => $this->barcode,
            ...$this->resource->normalPrices()->toArray(),
            'selling' => [...$selling->toArray(), 'is_store_price' => $selling->isStorePrice],
            'has_store_prices' => (int) $this->priced_stores > 0,
            'reorder_level' => (float) $this->reorder_level,
            'max_stock' => (float) $this->max_stock,
            'qty_on_hand' => (float) $this->qty_on_hand,
            'qty_reserved' => (float) $this->qty_reserved,
            'qty_available' => $this->availableQty(),
            'qty_damaged' => (float) $this->qty_damaged,
            'stores' => $this->whenLoaded('stocks', fn (): array => $this->storeRows()),
            'is_decimal_qty' => $this->is_decimal_qty,
            'is_active' => $this->is_active,
            'stock_status' => $this->stockStatus(),
            'has_cost' => $cost !== null,
            'price_history' => PriceChangeResource::collection($this->whenLoaded('priceChanges')),
        ];

        if (! ($request->user()?->can('view-cost') ?? false)) {
            return $data;
        }

        return [
            ...$data,
            'average_cost' => $cost,
            'gross_profit' => $profit,
            'margin_pct' => $profit !== null && $price > 0 ? round($profit / $price * 100, 1) : null,
            'markup_pct' => $profit !== null && $cost > 0 ? round($profit / $cost * 100, 1) : null,
            'stock_value' => round((float) $this->qty_valued * ($cost ?? 0), 2),
            'damaged_value' => round((float) $this->qty_damaged * ($cost ?? 0), 2),
        ];
    }

    /**
     * Every open store. Of the ones the user doesn't work in, only what they have to sell.
     *
     * @return list<array<string, mixed>>
     */
    private function storeRows(): array
    {
        $ownIds = app(CurrentStore::class)->accessibleIds();

        return array_values($this->stocks
            ->filter(fn (ProductStock $stock): bool => $stock->store->is_active)
            ->sortBy('store_id')
            ->map(function (ProductStock $stock) use ($ownIds): array {
                $isOwn = in_array($stock->store_id, $ownIds, true);
                $row = [
                    'store_id' => $stock->store_id,
                    'name' => $stock->store->name,
                    'is_own' => $isOwn,
                    'is_stocked' => $stock->is_stocked,
                    'qty_available' => $stock->availableQty(),
                ];

                return ! $isOwn ? $row : [
                    ...$row,
                    'qty_on_hand' => (float) $stock->qty_on_hand,
                    'qty_reserved' => (float) $stock->qty_reserved,
                    'qty_damaged' => (float) $stock->qty_damaged,
                    'reorder_level' => (float) $stock->reorder_level,
                    'max_stock' => (float) $stock->max_stock,
                    'is_low' => $stock->isLow(),
                    'is_out' => $stock->isOut(),
                    'prices' => $stock->prices()?->toArray(),
                ];
            })->all());
    }
}
