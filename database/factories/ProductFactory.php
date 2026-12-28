<?php

namespace Database\Factories;

use App\Models\Category;
use App\Models\Product;
use App\Models\Store;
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
            'unit' => 'piece',
            'price' => $price,
            'min_price' => round($price * 0.9, 2),
            'average_cost' => round($price * 0.8, 2),
            'is_decimal_qty' => false,
            'is_active' => true,
        ];
    }

    /**
     * 50 on hand in the first store, unless `withStock()` says otherwise.
     */
    public function configure(): static
    {
        return $this->afterCreating(fn (Product $product) => $this->setStock($product, null, ['qty_on_hand' => 50, 'reorder_level' => 10, 'max_stock' => 100]));
    }

    /**
     * Stock in one store, the first one when none is given. Call it once per store.
     */
    public function withStock(float $qty, float $damaged = 0, float $reserved = 0, float $reorder = 10, float $max = 100, ?Store $store = null): static
    {
        return $this->afterCreating(fn (Product $product) => $this->setStock($product, $store, [
            'qty_on_hand' => $qty, 'qty_damaged' => $damaged, 'qty_reserved' => $reserved, 'reorder_level' => $reorder, 'max_stock' => $max,
        ]));
    }

    /**
     * @param  array<string, float|int>  $values
     */
    private function setStock(Product $product, ?Store $store, array $values): void
    {
        $product->stocks()->where('store_id', $store->id ?? Store::query()->min('id'))->update([...$values, 'is_stocked' => true]);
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
        return $this->state(fn (array $attributes): array => ['is_decimal_qty' => true, 'unit' => 'meter']);
    }
}
