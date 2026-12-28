<?php

namespace App\Http\Resources;

use App\Models\Customer;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;

/**
 * A row of Customers and of the counter's customer picker. Contact, tax and credit details are in `GET /customers/{id}`.
 *
 * @mixin Customer
 */
class CustomerListResource extends CustomerResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return Arr::only(parent::toArray($request), [
            'id', 'name', 'type_label', 'phone', 'terms_label', 'is_system', 'has_credit', 'available_credit', 'status', 'balance',
        ]);
    }
}
