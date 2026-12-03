<?php

namespace App\Http\Requests\Customer;

use Illuminate\Foundation\Http\FormRequest;

class IndexCustomerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('use-pos') || $this->user()->can('manage-customers');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:100'],
            'filter' => ['nullable', 'in:all,credit,overdue,nocredit'],
            'per_page' => ['nullable', 'integer', 'between:1,200'],
        ];
    }
}
