<?php

namespace App\Http\Resources;

use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptLine;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin GoodsReceipt
 */
class GoodsReceiptResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'number' => $this->number,
            'purchase_order_id' => $this->purchase_order_id,
            'purchase_order_number' => $this->whenLoaded('purchaseOrder', fn (): ?string => $this->purchaseOrder?->number),
            'store' => $this->whenLoaded('store', fn (): array => ['id' => $this->store->id, 'code' => $this->store->code, 'name' => $this->store->name]),
            'supplier' => $this->whenLoaded('supplier', fn (): array => ['id' => $this->supplier->id, 'name' => $this->supplier->name]),
            'delivery_receipt_no' => $this->delivery_receipt_no,
            'supplier_invoice_no' => $this->supplier_invoice_no,
            'freight' => (float) $this->freight,
            'total_value' => (float) $this->total_value,
            'damaged_value' => (float) $this->damaged_value,
            'received_by' => $this->whenLoaded('receiver', fn (): string => $this->receiver->name),
            'lines' => $this->whenLoaded('lines', fn (): array => $this->lines->map(fn (GoodsReceiptLine $line): array => [
                'product_id' => $line->product_id,
                'name' => $line->product->name,
                'unit' => $line->product->unit,
                'qty_good' => (float) $line->qty_good,
                'qty_damaged' => (float) $line->qty_damaged,
                'unit_cost' => (float) $line->unit_cost,
                'freight_share' => (float) $line->freight_share,
                'avg_cost_before' => $line->avg_cost_before !== null ? (float) $line->avg_cost_before : null,
                'avg_cost_after' => (float) $line->avg_cost_after,
            ])->all()),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
