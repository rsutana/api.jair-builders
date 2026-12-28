<?php

namespace App\Http\Resources;

use App\Models\Lookups\TransferStatus;
use App\Models\StockTransfer;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A row of Transfers; the items are in `GET /transfers/{id}`. Needs `lines_count` and `has_missing_lines`.
 *
 * @mixin StockTransfer
 */
class StockTransferListResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'number' => $this->number,
            'status' => $this->status,
            'status_label' => TransferStatus::label($this->status),
            'from_store' => ['name' => $this->fromStore->name],
            'to_store' => ['name' => $this->toStore->name],
            'sent_by' => $this->sender->name,
            'line_count' => (int) $this->lines_count,
            'has_missing' => $this->status === TransferStatus::RECEIVED && (bool) $this->resource->getAttribute('has_missing_lines'),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
