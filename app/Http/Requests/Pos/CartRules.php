<?php

namespace App\Http\Requests\Pos;

/**
 * Validation shared by every request that carries a cart.
 */
trait CartRules
{
    /**
     * @return array<string, mixed>
     */
    protected function cartRules(): array
    {
        return [
            'customer_id' => ['required', 'integer', 'exists:customers,id'],
            'lines' => ['required', 'array', 'min:1', 'max:100'],
            'lines.*.product_id' => ['required', 'integer', 'distinct', 'exists:products,id'],
            'lines.*.qty' => ['required', 'numeric', 'gt:0', 'max:999999'],
            'lines.*.discount_pct' => ['nullable', 'numeric', 'between:0,100'],
        ];
    }

    /**
     * @return list<array{product_id: int, qty: float, discount_pct: float}>
     */
    public function cartLines(): array
    {
        /** @var list<array{product_id: int|string, qty: float|int|string, discount_pct?: float|int|string|null}> $lines */
        $lines = $this->validated('lines');

        return array_map(fn (array $line): array => [
            'product_id' => (int) $line['product_id'],
            'qty' => (float) $line['qty'],
            'discount_pct' => (float) ($line['discount_pct'] ?? 0),
        ], $lines);
    }
}
