<?php

namespace App\Http\Requests\Product;

use Illuminate\Foundation\Http\FormRequest;

class IndexProductRequest extends FormRequest
{
    /**
     * Clerks read the catalog for the POS; everything cost-related is stripped by the resource.
     */
    public function authorize(): bool
    {
        return $this->user()->can('manage-products') || $this->user()->can('use-pos');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:100'],
            'filter' => ['nullable', 'in:all,low,out,nocost,damaged'],
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'brand_id' => ['nullable', 'integer', 'exists:brands,id'],
            'is_active' => ['nullable', 'boolean'],
            'sort' => ['nullable', 'in:name,sku,price,qty_on_hand'],
            'per_page' => ['nullable', 'integer', 'between:1,500'],
        ];
    }
}
