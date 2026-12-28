<?php

namespace App\Http\Resources;

use App\Models\HeldSale;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin HeldSale
 */
class HeldSaleResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'number' => $this->number,
            'customer' => $this->whenLoaded('customer', fn (): CustomerResource => new CustomerResource($this->customer)),
            'user' => $this->whenLoaded('user', fn (): array => ['id' => $this->user->id, 'name' => $this->user->name]),
            'lines' => $this->whenLoaded('lines', fn (): array => $this->lines->map(fn ($line): array => [
                'product_id' => $line->product_id,
                'qty' => (float) $line->qty,
                'discount_pct' => (float) $line->discount_pct,
                'product' => new ProductResource($line->product),
            ])->all()),
            'estimated_total' => $this->whenLoaded('lines', fn (): float => round($this->lines->sum(fn ($line): float => (float) $line->qty * $line->product->prices()->forQty((float) $line->qty) * (1 - (float) $line->discount_pct / 100)), 2)),
            'released_at' => $this->released_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
