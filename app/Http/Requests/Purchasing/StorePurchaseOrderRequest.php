<?php

namespace App\Http\Requests\Purchasing;

use Illuminate\Foundation\Http\FormRequest;

class StorePurchaseOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('manage-purchasing');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'supplier_id' => ['required', 'integer', 'exists:suppliers,id'],
            'due_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:255'],
            'status' => ['required', 'in:draft,ordered'],
            'lines' => ['required', 'array', 'min:1', 'max:100'],
            'lines.*.product_id' => ['required', 'integer', 'distinct', 'exists:products,id'],
            'lines.*.qty_ordered' => ['required', 'numeric', 'gt:0'],
            'lines.*.unit_cost' => ['required', 'numeric', 'gte:0'],
        ];
    }

    /**
     * @return array{supplier_id: int, due_date: string|null, notes: string|null, status: string, lines: list<array{product_id: int, qty_ordered: float, unit_cost: float}>}
     */
    public function orderData(): array
    {
        /** @var list<array{product_id: int|string, qty_ordered: float|int|string, unit_cost: float|int|string}> $lines */
        $lines = $this->validated('lines');

        return [
            'supplier_id' => (int) $this->validated('supplier_id'),
            'due_date' => $this->validated('due_date'),
            'notes' => $this->validated('notes'),
            'status' => (string) $this->validated('status'),
            'lines' => array_map(fn (array $line): array => [
                'product_id' => (int) $line['product_id'],
                'qty_ordered' => (float) $line['qty_ordered'],
                'unit_cost' => (float) $line['unit_cost'],
            ], $lines),
        ];
    }
}
