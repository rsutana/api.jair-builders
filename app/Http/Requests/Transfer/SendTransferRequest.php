<?php

namespace App\Http\Requests\Transfer;

use Illuminate\Foundation\Http\FormRequest;

/**
 * `store_id` (read by CurrentStore) is the store that sends.
 */
class SendTransferRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('transfer-stock');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'to_store_id' => ['required', 'integer', 'exists:stores,id'],
            'note' => ['nullable', 'string', 'max:255'],
            'lines' => ['required', 'array', 'min:1', 'max:100'],
            'lines.*.product_id' => ['required', 'integer', 'distinct', 'exists:products,id'],
            'lines.*.qty' => ['required', 'numeric', 'gt:0', 'max:999999'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'to_store_id.required' => 'Pick the store it goes to.',
            'lines.required' => 'Add at least one product.',
        ];
    }

    /**
     * @return list<array{product_id: int, qty: float}>
     */
    public function transferLines(): array
    {
        /** @var list<array{product_id: int|string, qty: float|int|string}> $lines */
        $lines = $this->validated('lines');

        return array_map(fn (array $line): array => ['product_id' => (int) $line['product_id'], 'qty' => round((float) $line['qty'], 3)], $lines);
    }
}
