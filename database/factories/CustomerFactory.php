<?php

namespace Database\Factories;

use App\Models\Customer;
use App\Models\Lookups\CustomerType;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Customer>
 */
class CustomerFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->company(),
            'type' => CustomerType::BUSINESS,
            'phone' => fake()->numerify('09## ### ####'),
            'credit_limit' => 0,
            'terms_days' => 0,
            'is_system' => false,
            'is_active' => true,
        ];
    }

    public function walkIn(): static
    {
        return $this->state(fn (array $attributes): array => [
            'name' => 'Walk-in Customer',
            'type' => CustomerType::SYSTEM,
            'phone' => null,
            'is_system' => true,
        ]);
    }

    public function withCredit(float $limit = 50000, int $termsDays = 30): static
    {
        return $this->state(fn (array $attributes): array => [
            'credit_limit' => $limit,
            'terms_days' => $termsDays,
        ]);
    }
}
