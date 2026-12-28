<?php

namespace App\Http\Requests\Product;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexProductRequest extends FormRequest
{
    /**
     * Clerks read the catalog for the POS and transfers; everything cost-related is stripped by the resource.
     */
    public function authorize(): bool
    {
        return $this->user()->can('manage-products') || $this->user()->can('use-pos') || $this->user()->can('transfer-stock');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:100'],
            'view' => ['nullable', 'in:table,stock,option,pos'],
            'filter' => ['nullable', 'in:all,low,out,nocost,damaged'],
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'brand_id' => ['nullable', 'integer', 'exists:brands,id'],
            'supplier_id' => ['nullable', 'integer', 'exists:suppliers,id'],
            'is_active' => ['nullable', 'boolean'],
            'sort' => ['nullable', Rule::in(['relevance', ...$this->sortableColumns()])],
            'direction' => ['nullable', 'in:asc,desc'],
            'per_page' => ['nullable', 'integer', 'between:1,500'],
        ];
    }

    /**
     * Which screen asks: every one gets only the fields it shows. Nothing is the Products table.
     *
     * @return 'table'|'stock'|'option'|'pos'
     */
    public function view(): string
    {
        return $this->validated('view') ?? 'table';
    }

    /**
     * `relevance` is the best match first, so without a search there is only the name to go by.
     */
    public function sortColumn(): string
    {
        $sort = $this->validated('sort') ?? 'name';

        return $sort === 'relevance' ? 'name' : $sort;
    }

    /**
     * The order of a list by value gives the cost away, so it needs the same permission as the value itself.
     *
     * @return list<string>
     */
    private function sortableColumns(): array
    {
        $columns = ['name', 'sku', 'price', 'qty_on_hand', 'reorder_level', 'qty_damaged'];

        return $this->user()->can('view-cost') ? [...$columns, 'stock_value'] : $columns;
    }
}
