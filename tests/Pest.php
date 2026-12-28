<?php

use App\Models\Customer;
use App\Models\Lookups\Permission;
use App\Models\Lookups\Role;
use App\Models\Product;
use App\Models\ProductStock;
use App\Models\Sale;
use App\Models\Store;
use App\Models\StoreSetting;
use App\Models\User;
use App\Services\LookupRegistry;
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

/**
 * The store the migrations create.
 */
function mainStore(): Store
{
    return Store::query()->orderBy('id')->firstOrFail();
}

/**
 * A further store. Owners see it at once, others after `User::factory()->inStores()`.
 */
function makeStore(string $name = 'Antipolo', string $code = 'ANT'): Store
{
    return Store::factory()->create(['name' => $name, 'code' => $code]);
}

/**
 * What a store has of a product now; the first store when none is given.
 */
function stockOf(Product $product, ?Store $store = null): ProductStock
{
    return $product->stocks()->where('store_id', ($store ?? mainStore())->id)->firstOrFail();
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

/**
 * Someone who runs the back office of these stores only: every permission except seeing all stores.
 */
function makeManager(Store ...$stores): User
{
    $role = Role::query()->firstOrCreate(['code' => 'manager'], ['name' => 'Manager']);
    $role->permissions()->sync(Permission::query()->where('code', '!=', 'view-all-stores')->where('code', '!=', 'use-time-clock')->pluck('code'));
    app(LookupRegistry::class)->forget();

    return User::factory()->inStores(...$stores)->create(['role' => $role->code]);
}

/**
 * Ring up a cash sale as this user, in this store.
 */
function sellIn(Store $store, User $user, Product $product, float|int $qty): Sale
{
    $id = test()->actingAs($user)->postJson('/api/v1/sales', [
        'store_id' => $store->id, 'customer_id' => Customer::walkIn()->id, 'lines' => [cartLine($product, $qty)], 'payment_method' => 'cash', 'amount_received' => 999999,
    ])->assertCreated()->json('id');

    return Sale::query()->findOrFail($id);
}
