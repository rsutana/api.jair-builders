<?php

namespace App\Http\Requests\Stock;

use Illuminate\Foundation\Http\FormRequest;

class DamagedStockRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('manage-stock');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'qty' => ['nullable', 'numeric', 'gt:0'],
        ];
    }
}
