<?php

namespace Database\Factories;

use App\Enums\PaymentMethod;
use App\Enums\SaleStatus;
use App\Models\Customer;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A posted sale without lines, for list and balance tests. Use the API for full sales.
 *
 * @extends Factory<Sale>
 */
class SaleFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $total = fake()->randomFloat(2, 100, 5000);

        return [
            'number' => 'INV-'.now()->year.'-'.fake()->unique()->numerify('9####'),
            'customer_id' => Customer::factory(),
            'cashier_id' => User::factory(),
            'status' => SaleStatus::Completed,
            'subtotal' => round($total / 1.12, 2),
            'discount_total' => 0,
            'vat_total' => round($total - $total / 1.12, 2),
            'total' => $total,
            'payment_method' => PaymentMethod::Cash,
            'balance_due' => 0,
        ];
    }
}
