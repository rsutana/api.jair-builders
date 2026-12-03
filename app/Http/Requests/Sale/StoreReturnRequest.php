<?php

namespace App\Http\Requests\Sale;

use App\Enums\RefundMethod;
use App\Models\Sale;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreReturnRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var Sale $sale */
        $sale = $this->route('sale');

        return $this->user()->can('create-returns') && $this->user()->can('view', $sale);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'max:120'],
            'refund_method' => ['required', Rule::enum(RefundMethod::class)],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.sale_line_id' => ['required', 'integer', 'distinct'],
            'lines.*.qty_good' => ['nullable', 'numeric', 'gte:0'],
            'lines.*.qty_damaged' => ['nullable', 'numeric', 'gte:0'],
            'authorization_ids' => ['nullable', 'array'],
            'authorization_ids.*' => ['integer'],
            'preview' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return list<array{sale_line_id: int, qty_good: float, qty_damaged: float}>
     */
    public function returnLines(): array
    {
        /** @var list<array{sale_line_id: int|string, qty_good?: float|int|string|null, qty_damaged?: float|int|string|null}> $lines */
        $lines = $this->validated('lines');

        return array_map(fn (array $line): array => [
            'sale_line_id' => (int) $line['sale_line_id'],
            'qty_good' => (float) ($line['qty_good'] ?? 0),
            'qty_damaged' => (float) ($line['qty_damaged'] ?? 0),
        ], $lines);
    }

    /**
     * @return array{reason: string, refund_method: string, lines: list<array{sale_line_id: int, qty_good: float, qty_damaged: float}>, authorization_ids: list<int>}
     */
    public function returnData(): array
    {
        return [
            'reason' => (string) $this->validated('reason'),
            'refund_method' => (string) $this->validated('refund_method'),
            'lines' => $this->returnLines(),
            'authorization_ids' => array_map(intval(...), array_values((array) $this->validated('authorization_ids', []))),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['reason.required' => 'Pick a reason.'];
    }
}
