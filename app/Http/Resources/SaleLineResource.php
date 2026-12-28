<?php

namespace App\Http\Resources;

use App\Models\SaleLine;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin SaleLine
 */
class SaleLineResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'product_id' => $this->product_id,
            'sku' => $this->product->sku,
            'name' => $this->product->name,
            'unit' => $this->product->unit,
            'is_decimal_qty' => $this->product->is_decimal_qty,
            'qty' => (float) $this->qty,
            'qty_returned' => (float) $this->qty_returned,
            'qty_returnable' => $this->returnableQty(),
            'regular_price' => (float) $this->regular_price,
            'unit_price' => (float) $this->unit_price,
            'discount_pct' => (float) $this->discount_pct,
            'discount_amount' => (float) $this->discount_amount,
            'line_total' => (float) $this->line_total,
            'is_over_stock' => $this->is_over_stock,
            'is_below_min_price' => $this->is_below_min_price,
            'qty_on_hand_after' => $this->when($this->product->hasStockLoaded(), fn (): float => (float) $this->product->qty_on_hand),
        ];
    }
}
