<?php

namespace App\Http\Requests\Customer;

use Illuminate\Foundation\Http\FormRequest;

class UpdateCreditRequest extends FormRequest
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
            'credit_limit' => ['required', 'numeric', 'gte:0', 'max:99999999'],
            'terms_days' => ['required_unless:credit_limit,0', 'nullable', 'integer', 'in:0,7,15,30,60'],
        ];
    }
}
