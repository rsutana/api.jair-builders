<?php

namespace App\Http\Requests\Transfer;

use Illuminate\Foundation\Http\FormRequest;

class ReceiveTransferRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('receive', $this->route('transfer'));
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'note' => ['nullable', 'string', 'max:255'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.line_id' => ['required', 'integer', 'distinct'],
            'lines.*.qty_good' => ['required', 'numeric', 'gte:0'],
            'lines.*.qty_damaged' => ['nullable', 'numeric', 'gte:0'],
        ];
    }

    /**
     * @return list<array{line_id: int, qty_good: float, qty_damaged: float}>
     */
    public function counts(): array
    {
        /** @var list<array{line_id: int|string, qty_good: float|int|string, qty_damaged?: float|int|string|null}> $lines */
        $lines = $this->validated('lines');

        return array_map(fn (array $line): array => [
            'line_id' => (int) $line['line_id'],
            'qty_good' => round((float) $line['qty_good'], 3),
            'qty_damaged' => round((float) ($line['qty_damaged'] ?? 0), 3),
        ], $lines);
    }
}
