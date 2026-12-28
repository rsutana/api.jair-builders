<?php

namespace App\Http\Resources;

use App\Models\Lookups\PurchaseOrderStatus;
use App\Models\PurchaseOrder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A card of Purchase orders; the items are in `GET /purchase-orders/{id}`. Needs the count and sums of the lines.
 *
 * @mixin PurchaseOrder
 */
class PurchaseOrderListResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $sum = fn (string $column): float => (float) $this->resource->getAttribute("lines_sum_{$column}");

        return [
            'id' => $this->id,
            'number' => $this->number,
            'status' => $this->status,
            'status_label' => PurchaseOrderStatus::label($this->status),
            'store' => ['name' => $this->store->name],
            'supplier' => ['name' => $this->supplier->name],
            'ordered_at' => $this->ordered_at?->toIso8601String(),
            'due_date' => $this->due_date?->toDateString(),
            'total' => (float) $this->total,
            'line_count' => (int) $this->lines_count,
            'received_pct' => PurchaseOrder::receivedPct($sum('qty_ordered'), $sum('qty_received') + $sum('qty_damaged')),
        ];
    }
}
