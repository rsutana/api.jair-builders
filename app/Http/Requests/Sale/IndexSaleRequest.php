<?php

namespace App\Http\Requests\Sale;

use Illuminate\Foundation\Http\FormRequest;

class IndexSaleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('view-own-sales');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'day' => ['nullable', 'in:today,yesterday,week,month,all'],
            'search' => ['nullable', 'string', 'max:60'],
            'customer_id' => ['nullable', 'integer', 'exists:customers,id'],
            'status' => ['nullable', 'in:completed,voided'],
            'per_page' => ['nullable', 'integer', 'between:1,200'],
        ];
    }
}
