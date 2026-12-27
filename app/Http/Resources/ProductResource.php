<?php

namespace App\Http\Resources;

use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Product
 */
class ProductResource extends JsonResource
{
    /**
     * Cost, margin and stock value are Owner-only: clerks never receive them.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $price = (float) $this->price;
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
            'price' => $price,
            'wholesale_price' => $this->wholesale_price !== null ? (float) $this->wholesale_price : null,
            'wholesale_min_qty' => $this->wholesale_min_qty !== null ? (float) $this->wholesale_min_qty : null,
            'min_price' => (float) $this->min_price,
            'reorder_level' => (float) $this->reorder_level,
            'max_stock' => (float) $this->max_stock,
            'qty_on_hand' => (float) $this->qty_on_hand,
            'qty_reserved' => (float) $this->qty_reserved,
            'qty_available' => $this->availableQty(),
            'qty_damaged' => (float) $this->qty_damaged,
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
            'stock_value' => round(max(0.0, (float) $this->qty_on_hand) * ($cost ?? 0), 2),
            'damaged_value' => round((float) $this->qty_damaged * ($cost ?? 0), 2),
        ];
    }
}
