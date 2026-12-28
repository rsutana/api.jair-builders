<?php

namespace App\Http\Resources;

use App\Models\Lookups\TransferStatus;
use App\Models\StockTransfer;
use App\Models\StockTransferLine;
use App\Services\CurrentStore;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin StockTransfer
 */
class StockTransferResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $ownIds = app(CurrentStore::class)->accessibleIds();
        $isReceived = $this->status === TransferStatus::RECEIVED;

        return [
            'id' => $this->id,
            'number' => $this->number,
            'status' => $this->status,
            'status_label' => TransferStatus::label($this->status),
            'from_store' => ['id' => $this->fromStore->id, 'name' => $this->fromStore->name],
            'to_store' => ['id' => $this->toStore->id, 'name' => $this->toStore->name],
            'note' => $this->note,
            'closing_note' => $this->closing_note,
            'sent_by' => $this->sender->name,
            'closed_by' => $this->closer?->name,
            'line_count' => $this->lines->count(),
            'has_missing' => $isReceived && $this->lines->contains(fn (StockTransferLine $line): bool => $line->missingQty() > 0),
            'lines' => $this->lines->map(fn (StockTransferLine $line): array => [
                'id' => $line->id,
                'product_id' => $line->product_id,
                'sku' => $line->product->sku,
                'name' => $line->product->name,
                'unit' => $line->product->unit,
                'is_decimal_qty' => $line->product->is_decimal_qty,
                'qty_sent' => (float) $line->qty_sent,
                'qty_received' => (float) $line->qty_received,
                'qty_damaged' => (float) $line->qty_damaged,
                'qty_missing' => $isReceived ? $line->missingQty() : 0.0,
            ])->all(),
            'can_receive' => $this->resource->isInTransit() && in_array($this->to_store_id, $ownIds, true),
            'can_cancel' => $this->resource->isInTransit() && in_array($this->from_store_id, $ownIds, true),
            'created_at' => $this->created_at?->toIso8601String(),
            'closed_at' => $this->closed_at?->toIso8601String(),
        ];
    }
}
