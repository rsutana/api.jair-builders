<?php

namespace App\Http\Requests\Product;

use App\Models\Lookups\Unit;
use Illuminate\Foundation\Http\FormRequest;

class StoreProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('manage-products');
    }

    protected function prepareForValidation(): void
    {
        if ($this->filled('sku')) {
            $this->merge(['sku' => strtoupper(trim((string) $this->input('sku')))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'sku' => ['required', 'string', 'max:40', 'regex:/^[A-Z0-9-]+$/', 'unique:products,sku'],
            'name' => ['required', 'string', 'max:160'],
            'category_id' => ['required', 'integer', 'exists:categories,id'],
            'brand_id' => ['nullable', 'integer', 'exists:brands,id'],
            'preferred_supplier_id' => ['nullable', 'integer', 'exists:suppliers,id'],
            'unit' => ['required', Unit::rule()],
            'barcode' => ['nullable', 'string', 'max:64', 'unique:products,barcode'],
            'price' => ['required', 'numeric', 'gt:0', 'max:9999999'],
            'average_cost' => ['nullable', 'numeric', 'gte:0', 'max:9999999'],
            'min_price' => ['nullable', 'numeric', 'gt:0', 'lte:price'],
            'wholesale_price' => ['nullable', 'required_with:wholesale_min_qty', 'numeric', 'gt:0', 'lt:price'],
            'wholesale_min_qty' => ['nullable', 'required_with:wholesale_price', 'numeric', 'gt:1'],
            'reorder_level' => ['nullable', 'numeric', 'gte:0'],
            'max_stock' => ['nullable', 'numeric', 'gte:0'],
            'is_decimal_qty' => ['boolean'],
            'opening_qty' => ['nullable', 'numeric', 'gte:0'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'sku.unique' => 'This SKU already exists. Use another SKU.',
            'sku.regex' => 'Letters, numbers and dashes only.',
            'min_price.lte' => 'Minimum price can’t be above the selling price.',
            'wholesale_price.lt' => 'Wholesale price must be lower than the selling price.',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function productData(): array
    {
        $data = $this->validated();
        $data['reorder_level'] ??= 0;
        $data['max_stock'] ??= 0;
        $data['is_decimal_qty'] = $this->boolean('is_decimal_qty');

        return $data;
    }
}
