<?php

namespace App\Http\Requests\Stock;

use App\Models\Lookups\StockMovementType;
use Illuminate\Foundation\Http\FormRequest;

class IndexMovementRequest extends FormRequest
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
            'product_id' => ['nullable', 'integer', 'exists:products,id'],
            'type' => ['nullable', StockMovementType::rule()],
            'search' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'between:1,200'],
        ];
    }
}
