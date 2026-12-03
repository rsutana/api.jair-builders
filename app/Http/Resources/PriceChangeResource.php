<?php

namespace App\Http\Resources;

use App\Models\PriceChange;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin PriceChange
 */
class PriceChangeResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'number' => $this->number,
            'old_price' => $this->old_price !== null ? (float) $this->old_price : null,
            'new_price' => (float) $this->new_price,
            'old_min_price' => $this->old_min_price !== null ? (float) $this->old_min_price : null,
            'new_min_price' => $this->new_min_price !== null ? (float) $this->new_min_price : null,
            'user' => $this->whenLoaded('user', fn (): array => ['id' => $this->user->id, 'name' => $this->user->name]),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
