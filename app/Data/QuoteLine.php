<?php

namespace App\Data;

use App\Models\Product;

final readonly class QuoteLine
{
    public function __construct(
        public Product $product,
        public float $qty,
        public float $regularPrice,
        public float $unitPrice,
        public float $gross,
        public float $discountPct,
        public float $discountAmount,
        public float $lineTotal,
        public bool $isWholesale,
        public bool $isOverStock,
        public bool $isBelowMinPrice,
    ) {}

    public function effectiveUnitPrice(): float
    {
        return $this->qty > 0 ? round($this->lineTotal / $this->qty, 4) : 0.0;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'product_id' => $this->product->id,
            'sku' => $this->product->sku,
            'name' => $this->product->name,
            'unit' => $this->product->unit->value,
            'qty' => $this->qty,
            'qty_available' => $this->product->availableQty(),
            'regular_price' => $this->regularPrice,
            'unit_price' => $this->unitPrice,
            'gross' => $this->gross,
            'discount_pct' => $this->discountPct,
            'discount_amount' => $this->discountAmount,
            'line_total' => $this->lineTotal,
            'is_wholesale' => $this->isWholesale,
            'wholesale_min_qty' => $this->product->wholesale_min_qty !== null ? (float) $this->product->wholesale_min_qty : null,
            'is_over_stock' => $this->isOverStock,
            'is_below_min_price' => $this->isBelowMinPrice,
        ];
    }
}
