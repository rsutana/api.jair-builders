<?php

use App\Models\Customer;
use App\Models\Product;
use App\Models\StoreSetting;
use App\Models\User;
use App\Services\SettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Unit/Services');

/**
 * Create the store settings row and the walk-in customer every store has.
 *
 * @param  array<string, mixed>  $settings
 */
function seedStore(array $settings = []): StoreSetting
{
    Customer::factory()->walkIn()->create();
    app(SettingsService::class)->forget();

    return StoreSetting::query()->create([...SettingsService::defaults(), ...$settings]);
}

/**
 * Change store settings mid-test.
 *
 * @param  array<string, mixed>  $settings
 */
function seedSettings(array $settings): StoreSetting
{
    $row = StoreSetting::query()->firstOrFail();
    $row->update([...SettingsService::defaults(), ...$settings]);
    app(SettingsService::class)->forget();

    return $row;
}

/**
 * A cart line for POST /pos/quote, /sales and /held-sales.
 *
 * @return array{product_id: int, qty: float|int, discount_pct: float|int}
 */
function cartLine(Product $product, float|int $qty, float|int $discount = 0): array
{
    return ['product_id' => $product->id, 'qty' => $qty, 'discount_pct' => $discount];
}

function makeOwner(array $attributes = []): User
{
    return User::factory()->owner()->create($attributes);
}

function makeClerk(array $attributes = []): User
{
    return User::factory()->clerk()->create($attributes);
}

function makeEmployee(array $attributes = []): User
{
    return User::factory()->employee()->create($attributes);
}

function actingAsOwner(array $attributes = []): User
{
    $owner = makeOwner($attributes);
    test()->actingAs($owner);

    return $owner;
}

function actingAsClerk(array $attributes = []): User
{
    $clerk = makeClerk($attributes);
    test()->actingAs($clerk);

    return $clerk;
}

function actingAsEmployee(array $attributes = []): User
{
    $employee = makeEmployee($attributes);
    test()->actingAs($employee);

    return $employee;
}
