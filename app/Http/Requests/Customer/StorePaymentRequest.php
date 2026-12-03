<?php

namespace App\Http\Requests\Customer;

use App\Enums\CustomerPaymentMethod;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePaymentRequest extends FormRequest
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
            'amount' => ['required', 'numeric', 'gt:0', 'max:99999999'],
            'method' => [$this->boolean('preview') ? 'nullable' : 'required', Rule::enum(CustomerPaymentMethod::class)],
            'reference' => ['nullable', 'string', 'max:60'],
            'preview' => ['sometimes', 'boolean'],
        ];
    }
}
