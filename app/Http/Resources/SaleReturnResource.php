<?php

namespace App\Http\Resources;

use App\Models\Lookups\RefundMethod;
use App\Models\SaleReturn;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin SaleReturn
 */
class SaleReturnResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'number' => $this->number,
            'sale_id' => $this->sale_id,
            'sale_number' => $this->whenLoaded('sale', fn (): string => $this->sale->number),
            'reason' => $this->reason,
            'refund_method' => $this->refund_method,
            'refund_method_label' => RefundMethod::label($this->refund_method),
            'refund_total' => (float) $this->refund_total,
            'user' => $this->whenLoaded('user', fn (): array => ['id' => $this->user->id, 'name' => $this->user->name]),
            'lines' => $this->whenLoaded('lines', fn (): array => $this->lines->map(fn ($line): array => [
                'sale_line_id' => $line->sale_line_id,
                'name' => $line->product->name,
                'unit' => $line->product->unit,
                'qty_good' => (float) $line->qty_good,
                'qty_damaged' => (float) $line->qty_damaged,
                'amount' => (float) $line->amount,
            ])->all()),
            'authorized_by' => $this->whenLoaded('authorizations', fn (): ?string => $this->authorizations->first()?->authorizer->name),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
