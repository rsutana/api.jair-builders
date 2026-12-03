<?php

namespace Database\Factories;

use App\Enums\Unit;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Product>
 */
class ProductFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $price = fake()->randomFloat(0, 20, 900);

        return [
            'sku' => strtoupper(fake()->unique()->bothify('???-###')),
            'name' => ucfirst(fake()->word().' '.fake()->word().' '.fake()->word()),
            'category_id' => Category::factory(),
            'unit' => Unit::Piece,
            'price' => $price,
            'min_price' => round($price * 0.9, 2),
            'average_cost' => round($price * 0.8, 2),
            'reorder_level' => 10,
            'max_stock' => 100,
            'qty_on_hand' => 50,
            'qty_reserved' => 0,
            'qty_damaged' => 0,
            'is_decimal_qty' => false,
            'is_active' => true,
        ];
    }

    public function withStock(float $qty): static
    {
        return $this->state(fn (array $attributes): array => ['qty_on_hand' => $qty]);
    }

    public function priced(float $price, ?float $cost = null, ?float $minPrice = null): static
    {
        return $this->state(fn (array $attributes): array => [
            'price' => $price,
            'average_cost' => $cost,
            'min_price' => $minPrice ?? $price,
        ]);
    }

    public function wholesale(float $price, float $minQty): static
    {
        return $this->state(fn (array $attributes): array => [
            'wholesale_price' => $price,
            'wholesale_min_qty' => $minQty,
            'min_price' => min($price, (float) $attributes['min_price']),
        ]);
    }

    public function decimal(): static
    {
        return $this->state(fn (array $attributes): array => ['is_decimal_qty' => true, 'unit' => Unit::Meter]);
    }
}
