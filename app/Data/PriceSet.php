<?php

namespace App\Data;

/**
 * The prices a product sells at: the normal ones, or a store's own. A store's set replaces all of the
 * normal one, wholesale included.
 */
final readonly class PriceSet
{
    public function __construct(
        public float $price,
        public float $minPrice,
        public ?float $wholesalePrice = null,
        public ?float $wholesaleMinQty = null,
        public bool $isStorePrice = false,
    ) {}

    public function forQty(float $qty): float
    {
        return $this->wholesalePrice !== null && $this->wholesaleMinQty !== null && $qty >= $this->wholesaleMinQty
            ? $this->wholesalePrice
            : $this->price;
    }

    /**
     * @return array{price: float, min_price: float, wholesale_price: float|null, wholesale_min_qty: float|null}
     */
    public function toArray(): array
    {
        return [
            'price' => $this->price,
            'min_price' => $this->minPrice,
            'wholesale_price' => $this->wholesalePrice,
            'wholesale_min_qty' => $this->wholesaleMinQty,
        ];
    }
}
