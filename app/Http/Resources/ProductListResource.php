<?php

namespace App\Http\Resources;

use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A row of the Products table. Everything else about the product is in `GET /products/{id}`.
 *
 * @mixin Product
 */
class ProductListResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $selling = $this->resource->prices();
        $data = [
            'id' => $this->id,
            'sku' => $this->sku,
            'name' => $this->name,
            'category' => ['name' => $this->category->name],
            'brand' => $this->brand ? ['name' => $this->brand->name] : null,
            'unit' => $this->unit,
            'qty_available' => $this->availableQty(),
            'selling' => ['price' => $selling->price, 'is_store_price' => $selling->isStorePrice],
            'has_store_prices' => (int) $this->priced_stores > 0,
            'stock_status' => $this->stockStatus(),
        ];

        return ! ($request->user()?->can('view-cost') ?? false) ? $data : [
            ...$data,
            'average_cost' => $this->average_cost !== null ? (float) $this->average_cost : null,
            'margin_pct' => $this->resource->marginPct(),
        ];
    }
}
