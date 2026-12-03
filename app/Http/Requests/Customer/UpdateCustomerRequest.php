<?php

namespace App\Http\Requests\Customer;

use App\Enums\CustomerType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateCustomerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('manage-customers');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'string', 'max:160'],
            'type' => ['sometimes', Rule::in([CustomerType::Business->value, CustomerType::Individual->value])],
            'phone' => ['sometimes', 'nullable', 'string', 'max:40'],
            'tin' => ['sometimes', 'nullable', 'string', 'max:40'],
            'contact_person' => ['sometimes', 'nullable', 'string', 'max:120'],
            'address' => ['sometimes', 'nullable', 'string', 'max:255'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
