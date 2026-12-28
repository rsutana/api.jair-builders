<?php

namespace App\Http\Resources;

use App\Models\Lookups\StockMovementType;
use App\Models\StockMovement;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin StockMovement
 */
class StockMovementResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            'type_label' => StockMovementType::label($this->type),
            'bucket' => $this->bucket,
            'qty_change' => (float) $this->qty_change,
            'balance_after' => (float) $this->balance_after,
            'reference_number' => $this->reference_number,
            'note' => $this->note,
            'store' => $this->whenLoaded('store', fn (): array => ['id' => $this->store->id, 'code' => $this->store->code, 'name' => $this->store->name]),
            'product' => $this->whenLoaded('product', fn (): array => [
                'id' => $this->product->id,
                'sku' => $this->product->sku,
                'name' => $this->product->name,
                'unit' => $this->product->unit,
            ]),
            'user' => $this->whenLoaded('user', fn (): ?array => $this->user ? ['id' => $this->user->id, 'name' => $this->user->name] : null),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
