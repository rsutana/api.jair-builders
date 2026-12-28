<?php

namespace App\Http\Resources;

use App\Models\Lookups\PaymentMethod;
use App\Models\Sale;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Sale
 */
class SaleResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $user = $request->user();
        $returned = (float) $this->returned_total > 0;
        $hasReturns = $returned || ($this->returns_count ?? 0) > 0;

        return [
            'id' => $this->id,
            'number' => $this->number,
            'status' => $this->status,
            'display_status' => match (true) {
                $this->isVoided() => 'voided',
                $returned && (float) $this->returned_total + 0.01 >= (float) $this->total => 'returned',
                $returned => 'partly_returned',
                PaymentMethod::option($this->payment_method)->isCharge() && (float) $this->balance_due > 0 => 'on_account',
                default => 'paid',
            },
            // With what its receipt prints; empty fields are the company's.
            'store' => $this->whenLoaded('store', fn (): array => $this->store->only(['id', 'code', 'name', 'address', 'phone', 'tin', 'receipt_footer'])),
            'customer' => $this->whenLoaded('customer', fn (): array => ['id' => $this->customer->id, 'name' => $this->customer->name, 'is_system' => $this->customer->is_system]),
            'cashier' => $this->whenLoaded('cashier', fn (): array => ['id' => $this->cashier->id, 'name' => $this->cashier->name]),
            'payment_method' => $this->payment_method,
            'payment_method_label' => PaymentMethod::label($this->payment_method),
            'payment_reference' => $this->payment_reference,
            'subtotal' => (float) $this->subtotal,
            'discount_total' => (float) $this->discount_total,
            'vat_total' => (float) $this->vat_total,
            'total' => (float) $this->total,
            'amount_received' => $this->amount_received !== null ? (float) $this->amount_received : null,
            'change_due' => $this->change_due !== null ? (float) $this->change_due : null,
            'balance_due' => (float) $this->balance_due,
            'due_date' => $this->due_date?->toDateString(),
            'returned_total' => (float) $this->returned_total,
            'void_number' => $this->void_number,
            'void_reason' => $this->void_reason,
            'voided_at' => $this->voided_at?->toIso8601String(),
            'voided_by' => $this->whenLoaded('voider', fn (): ?string => $this->voider?->name),
            'lines' => SaleLineResource::collection($this->whenLoaded('lines')),
            'returns' => SaleReturnResource::collection($this->whenLoaded('returns')),
            'can_void' => $user !== null && ! $this->isVoided() && ! $hasReturns && ($user->hasPermission('void-past-sales') || (bool) $this->created_at?->isToday()),
            'can_return' => $user !== null && $user->can('create-returns') && ! $this->isVoided() && (float) $this->returned_total + 0.01 < (float) $this->total,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
