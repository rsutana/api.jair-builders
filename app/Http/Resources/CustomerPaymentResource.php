<?php

namespace App\Http\Resources;

use App\Models\CustomerPayment;
use App\Models\Lookups\PaymentMethod;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin CustomerPayment
 */
class CustomerPaymentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'number' => $this->number,
            'amount' => (float) $this->amount,
            'method' => $this->method,
            'method_label' => PaymentMethod::label($this->method),
            'reference' => $this->reference,
            'allocations' => $this->whenLoaded('allocations', fn (): array => $this->allocations->map(fn ($allocation): array => [
                'sale_number' => $allocation->sale->number,
                'amount' => (float) $allocation->amount,
                'balance_after' => (float) $allocation->sale->balance_due,
            ])->all()),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
