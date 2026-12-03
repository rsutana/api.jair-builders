<?php

namespace App\Http\Resources;

use App\Models\Customer;
use App\Models\Lookups\CustomerType;
use App\Services\CustomerAccountService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Clerks see how much a customer may still charge; balances, limits and overdue amounts are Owner-only.
 *
 * Controllers listing many customers pre-compute `account` (balance + overdue) to avoid one query per row.
 *
 * @mixin Customer
 */
class CustomerResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $accounts = app(CustomerAccountService::class);
        /** @var array{balance: float, overdue: float}|null $account */
        $account = $this->resource->getAttribute('account');
        $balance = $account['balance'] ?? $accounts->balance($this->resource);
        $overdue = $account['overdue'] ?? $accounts->overdue($this->resource);
        $limit = (float) $this->credit_limit;
        $available = round(max(0, $limit - $balance), 2);

        $data = [
            'id' => $this->id,
            'name' => $this->name,
            'type' => $this->type,
            'type_label' => CustomerType::label($this->type),
            'phone' => $this->phone,
            'terms_days' => $this->terms_days,
            'terms_label' => $limit > 0 ? 'Net '.$this->terms_days : 'Cash only',
            'is_system' => $this->is_system,
            'has_credit' => $limit > 0,
            'available_credit' => $available,
            'status' => $accounts->status($this->resource, $overdue, $available),
        ];

        if (! $request->user()?->can('manage-customers')) {
            return $data;
        }

        return [
            ...$data,
            'tin' => $this->tin,
            'contact_person' => $this->contact_person,
            'address' => $this->address,
            'credit_limit' => $limit,
            'balance' => $balance,
            'overdue' => $overdue,
            'is_active' => $this->is_active,
        ];
    }
}
