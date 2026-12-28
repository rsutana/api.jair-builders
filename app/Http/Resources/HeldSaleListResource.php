<?php

namespace App\Http\Resources;

use App\Models\HeldSale;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A line of the held sales; resuming one answers with its cart.
 *
 * @mixin HeldSale
 */
class HeldSaleListResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'number' => $this->number,
            'customer' => ['name' => $this->customer->name],
            'user' => ['name' => $this->user->name],
            'line_count' => $this->lines->count(),
            'estimated_total' => $this->resource->estimatedTotal(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
