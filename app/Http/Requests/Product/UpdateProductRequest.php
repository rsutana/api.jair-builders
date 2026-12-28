<?php

namespace App\Http\Requests\Product;

use App\Models\Lookups\Unit;
use App\Models\Product;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateProductRequest extends FormRequest
{
    use StockRowRules;

    public function authorize(): bool
    {
        return $this->user()->can('manage-products');
    }

    /**
     * A new price or minimum price goes through ProductService::changePrice(), so it is logged.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var Product $product */
        $product = $this->route('product');

        return [
            'name' => ['sometimes', 'required', 'string', 'max:160'],
            'category_id' => ['sometimes', 'integer', 'exists:categories,id'],
            'brand_id' => ['sometimes', 'nullable', 'integer', 'exists:brands,id'],
            'preferred_supplier_id' => ['sometimes', 'nullable', 'integer', 'exists:suppliers,id'],
            'unit' => ['sometimes', Unit::rule()],
            'barcode' => ['sometimes', 'nullable', 'string', 'max:64', Rule::unique('products', 'barcode')->ignore($product->id)],
            'price' => ['sometimes', 'required', 'numeric', 'gt:0', 'max:9999999'],
            'min_price' => ['sometimes', 'required', 'numeric', 'gt:0'],
            'wholesale_price' => ['sometimes', 'nullable', 'numeric', 'gt:0', $this->has('price') ? 'lt:price' : 'lt:'.(float) $product->price],
            'wholesale_min_qty' => ['sometimes', 'nullable', 'required_with:wholesale_price', 'numeric', 'gt:1'],
            'is_decimal_qty' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
            ...$this->stockRowRules(),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['price.gt' => 'Enter a price greater than 0.', ...$this->stockRowMessages()];
    }

    /**
     * @return array<string, mixed>
     */
    public function productData(): array
    {
        return $this->validated();
    }
}
