<?php

namespace App\Http\Resources;

use App\Models\Product;
use App\Models\ProductStock;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A product at the counter: its tile, its line in the cart, and where else it is in stock. Never has costs.
 *
 * @mixin Product
 */
class ProductCounterResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $selling = $this->resource->prices();

        return [
            'id' => $this->id,
            'sku' => $this->sku,
            'name' => $this->name,
            'barcode' => $this->barcode,
            'category_id' => $this->category_id,
            'category' => $this->whenLoaded('category', fn (): array => ['name' => $this->category->name, 'icon' => $this->category->icon]),
            'brand' => $this->whenLoaded('brand', fn (): ?array => $this->brand ? ['name' => $this->brand->name] : null),
            'unit' => $this->unit,
            'is_decimal_qty' => $this->is_decimal_qty,
            'selling' => ['price' => $selling->price, 'wholesale_price' => $selling->wholesalePrice, 'wholesale_min_qty' => $selling->wholesaleMinQty],
            'qty_available' => $this->availableQty(),
            'reorder_level' => (float) $this->reorder_level,
            'stock_status' => $this->stockStatus(),
            'stores' => $this->whenLoaded('stocks', fn (): array => array_values($this->stocks
                ->filter(fn (ProductStock $stock): bool => $stock->store->is_active)
                ->sortBy('store_id')
                ->map(fn (ProductStock $stock): array => ['store_id' => $stock->store_id, 'name' => $stock->store->name, 'qty_available' => $stock->availableQty()])
                ->all())),
        ];
    }
}
