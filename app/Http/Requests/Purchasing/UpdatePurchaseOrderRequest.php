<?php

namespace App\Http\Requests\Purchasing;

use Illuminate\Foundation\Http\FormRequest;

class UpdatePurchaseOrderRequest extends FormRequest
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
            'due_date' => ['sometimes', 'nullable', 'date'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:255'],
            'status' => ['sometimes', 'in:draft,ordered,received,cancelled'],
            'lines' => ['sometimes', 'array', 'min:1', 'max:100'],
            'lines.*.product_id' => ['required_with:lines', 'integer', 'distinct', 'exists:products,id'],
            'lines.*.qty_ordered' => ['required_with:lines', 'numeric', 'gt:0'],
            'lines.*.unit_cost' => ['required_with:lines', 'numeric', 'gte:0'],
        ];
    }

    /**
     * @return array{due_date?: string|null, notes?: string|null, status?: string, lines?: list<array{product_id: int, qty_ordered: float, unit_cost: float}>}
     */
    public function orderData(): array
    {
        $data = [];

        foreach (['due_date', 'notes'] as $key) {
            if ($this->has($key)) {
                $data[$key] = $this->validated($key);
            }
        }

        if ($this->has('status')) {
            $data['status'] = (string) $this->validated('status');
        }

        if ($this->has('lines')) {
            /** @var list<array{product_id: int|string, qty_ordered: float|int|string, unit_cost: float|int|string}> $lines */
            $lines = $this->validated('lines');
            $data['lines'] = array_map(fn (array $line): array => [
                'product_id' => (int) $line['product_id'],
                'qty_ordered' => (float) $line['qty_ordered'],
                'unit_cost' => (float) $line['unit_cost'],
            ], $lines);
        }

        return $data;
    }
}
