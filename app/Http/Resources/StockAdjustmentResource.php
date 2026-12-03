<?php

namespace App\Http\Resources;

use App\Models\Lookups\AdjustmentReason;
use App\Models\StockAdjustment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin StockAdjustment
 */
class StockAdjustmentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'number' => $this->number,
            'mode' => $this->mode,
            'reason' => $this->reason,
            'reason_label' => AdjustmentReason::label($this->reason),
            'counted_qty' => $this->counted_qty !== null ? (float) $this->counted_qty : null,
            'qty_before' => (float) $this->qty_before,
            'qty_change' => (float) $this->qty_change,
            'qty_after' => (float) $this->qty_after,
            'note' => $this->note,
            'product' => new ProductResource($this->whenLoaded('product')),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
