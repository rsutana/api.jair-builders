<?php

namespace App\Http\Resources;

use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A product to pick: the search preview, lookalikes and the reorder list, with what the forms behind them ask for.
 *
 * @mixin Product
 */
class ProductOptionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $data = [
            'id' => $this->id,
            'sku' => $this->sku,
            'name' => $this->name,
            'barcode' => $this->barcode,
            'category' => $this->whenLoaded('category', fn (): array => ['name' => $this->category->name, 'icon' => $this->category->icon]),
            'brand' => $this->whenLoaded('brand', fn (): ?array => $this->brand ? ['name' => $this->brand->name] : null),
            'unit' => $this->unit,
            'is_decimal_qty' => $this->is_decimal_qty,
            'is_active' => $this->is_active,
            'selling' => ['price' => $this->resource->prices()->price],
            'qty_available' => $this->availableQty(),
            'reorder_level' => (float) $this->reorder_level,
            'stock_status' => $this->stockStatus(),
        ];

        return ! ($request->user()?->can('view-cost') ?? false) ? $data : [
            ...$data,
            'average_cost' => $this->average_cost !== null ? (float) $this->average_cost : null,
        ];
    }
}
