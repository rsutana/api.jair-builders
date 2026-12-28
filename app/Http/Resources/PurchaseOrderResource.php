<?php

namespace App\Http\Resources;

use App\Models\Lookups\PurchaseOrderStatus;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderLine;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin PurchaseOrder
 */
class PurchaseOrderResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $ordered = $this->relationLoaded('lines') ? (float) $this->lines->sum('qty_ordered') : null;
        $arrived = $this->relationLoaded('lines') ? (float) $this->lines->sum(fn (PurchaseOrderLine $line): float => (float) $line->qty_received + (float) $line->qty_damaged) : null;

        return [
            'id' => $this->id,
            'number' => $this->number,
            'status' => $this->status,
            'status_label' => PurchaseOrderStatus::label($this->status),
            'store' => $this->whenLoaded('store', fn (): array => ['id' => $this->store->id, 'code' => $this->store->code, 'name' => $this->store->name]),
            'supplier' => $this->whenLoaded('supplier', fn (): array => ['id' => $this->supplier->id, 'name' => $this->supplier->name]),
            'ordered_at' => $this->ordered_at?->toIso8601String(),
            'due_date' => $this->due_date?->toDateString(),
            'notes' => $this->notes,
            'total' => (float) $this->total,
            'line_count' => $this->whenLoaded('lines', fn (): int => $this->lines->count()),
            'received_pct' => $ordered ? (int) round(($arrived ?? 0) / $ordered * 100) : null,
            'lines' => $this->whenLoaded('lines', fn (): array => $this->lines->map(fn (PurchaseOrderLine $line): array => [
                'id' => $line->id,
                'product_id' => $line->product_id,
                'sku' => $line->product->sku,
                'name' => $line->product->name,
                'unit' => $line->product->unit,
                'is_decimal_qty' => $line->product->is_decimal_qty,
                'qty_ordered' => (float) $line->qty_ordered,
                'unit_cost' => (float) $line->unit_cost,
                'qty_received' => (float) $line->qty_received,
                'qty_damaged' => (float) $line->qty_damaged,
                'qty_outstanding' => $line->outstandingQty(),
                'qty_on_hand' => $this->when($line->product->hasStockLoaded(), fn (): float => (float) $line->product->qty_on_hand),
                'average_cost' => $line->product->average_cost !== null ? (float) $line->product->average_cost : null,
            ])->all()),
            'receipts' => GoodsReceiptResource::collection($this->whenLoaded('receipts')),
            'created_by' => $this->whenLoaded('creator', fn (): string => $this->creator->name),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
