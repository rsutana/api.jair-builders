<?php

namespace App\Http\Requests\Product;

use Illuminate\Validation\Rule;

/**
 * What a product form says per store: levels, the store's own prices and, on a new product, opening stock.
 */
trait StockRowRules
{
    /**
     * @return array<string, mixed>
     */
    protected function stockRowRules(): array
    {
        return [
            'stocks' => ['sometimes', 'array'],
            'stocks.*.store_id' => ['required', 'integer', 'distinct', Rule::in($this->user()->accessibleStoreIds())],
            'stocks.*.reorder_level' => ['sometimes', 'numeric', 'gte:0'],
            'stocks.*.max_stock' => ['sometimes', 'numeric', 'gte:0'],
            'stocks.*.prices' => ['sometimes', 'nullable', 'array'],
            'stocks.*.prices.price' => ['required_with:stocks.*.prices', 'numeric', 'gt:0', 'max:9999999'],
            'stocks.*.prices.min_price' => ['nullable', 'numeric', 'gt:0', 'lte:stocks.*.prices.price'],
            'stocks.*.prices.wholesale_price' => ['nullable', 'required_with:stocks.*.prices.wholesale_min_qty', 'numeric', 'gt:0', 'lt:stocks.*.prices.price'],
            'stocks.*.prices.wholesale_min_qty' => ['nullable', 'required_with:stocks.*.prices.wholesale_price', 'numeric', 'gt:1'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function stockRowMessages(): array
    {
        return [
            'stocks.*.store_id.in' => 'You can’t change this store.',
            'stocks.*.prices.price.required_with' => 'Enter the price in this store.',
            'stocks.*.prices.min_price.lte' => 'Minimum price can’t be above the selling price.',
            'stocks.*.prices.wholesale_price.lt' => 'Wholesale price must be lower than the selling price.',
        ];
    }
}
