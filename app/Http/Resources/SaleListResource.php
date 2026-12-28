<?php

namespace App\Http\Resources;

use App\Models\Lookups\PaymentMethod;
use App\Models\Sale;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A row of Sales & returns. Payment, items and returns are in `GET /sales/{id}`.
 *
 * @mixin Sale
 */
class SaleListResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'number' => $this->number,
            'display_status' => $this->resource->displayStatus(),
            'store' => ['name' => $this->store->name],
            'customer' => ['name' => $this->customer->name],
            'cashier' => ['name' => $this->cashier->name],
            'payment_method_label' => PaymentMethod::label($this->payment_method),
            'total' => (float) $this->total,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
