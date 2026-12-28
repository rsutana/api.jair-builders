<?php

use App\Models\Customer;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\TimeEntry;
use App\Models\TimeShift;
use App\Models\User;

beforeEach(function () {
    seedStore();
    $this->main = mainStore();
    $this->branch = makeStore();
    $this->owner = makeOwner();
    $this->clerk = User::factory()->clerk()->inStores($this->branch)->create();
    $this->cement = Product::factory()->priced(285, 245)->withStock(100, reorder: 20)->withStock(10, damaged: 1, store: $this->branch)->create(['name' => 'Portland Cement']);
});

it('sells the stock of the store of the sale only', function () {
    $sale = sellIn($this->branch, $this->clerk, $this->cement, 4);

    expect($sale->store_id)->toBe($this->branch->id)
        ->and($sale->number)->toBe('INV-ANT-'.now()->year.'-00001')
        ->and((float) stockOf($this->cement, $this->branch)->qty_on_hand)->toBe(6.0)
        ->and((float) stockOf($this->cement)->qty_on_hand)->toBe(100.0);
});

it('uses the only store of a user who names none, and asks one with several', function () {
    $line = ['customer_id' => Customer::walkIn()->id, 'lines' => [cartLine($this->cement, 1)], 'payment_method' => 'cash', 'amount_received' => 1000];

    $this->actingAs($this->clerk)->postJson('/api/v1/sales', $line)->assertCreated()->assertJsonPath('store.name', 'Antipolo');
    $this->actingAs($this->owner)->postJson('/api/v1/sales', $line)->assertUnprocessable()->assertJsonValidationErrors(['store_id' => 'Pick a store first.']);
});

it('refuses to sell more than the store itself has', function () {
    $this->actingAs($this->clerk)->postJson('/api/v1/pos/quote', ['customer_id' => Customer::walkIn()->id, 'lines' => [cartLine($this->cement, 11)]])
        ->assertOk()
        ->assertJsonPath('needs_pin', true);
});

it('shows a user only the stores they work in', function () {
    $mainSale = sellIn($this->main, $this->owner, $this->cement, 1);
    $branchSale = sellIn($this->branch, $this->owner, $this->cement, 1);
    $manager = makeManager($this->branch);

    $this->actingAs($manager)->getJson('/api/v1/sales')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $branchSale->id);
    $this->getJson("/api/v1/sales/{$branchSale->id}")->assertOk();
    $this->getJson("/api/v1/sales/{$mainSale->id}")->assertForbidden();
    $this->postJson("/api/v1/sales/{$mainSale->id}/void", ['reason' => 'Wrong item'])->assertForbidden();
    $this->getJson("/api/v1/products/{$this->cement->id}")->assertOk()->assertJsonPath('qty_on_hand', 9)->assertJsonPath('stores.0.qty_available', 99)->assertJsonMissingPath('stores.0.qty_on_hand');
    $this->getJson('/api/v1/products?view=stock')->assertOk()->assertJsonPath('data.0.qty_on_hand', 9)->assertJsonPath('data.0.stores.*.name', ['Antipolo']);
    $this->getJson('/api/v1/products?view=pos')->assertOk()->assertJsonPath('data.0.stores.*.qty_available', [99, 9]);
    $this->getJson('/api/v1/me')->assertOk()->assertJsonCount(1, 'stores')->assertJsonPath('stores.0.code', 'ANT');
});

it('refuses a store the user does not work in, on every page', function (string $path) {
    $this->actingAs(makeManager($this->branch));

    $this->getJson("/api/v1/{$path}".(str_contains($path, '?') ? '&' : '?')."store_id={$this->branch->id}")->assertOk();
    $this->getJson("/api/v1/{$path}".(str_contains($path, '?') ? '&' : '?')."store_id={$this->main->id}")->assertForbidden();
})->with([
    'products', 'stock/movements', 'sales', 'held-sales', 'purchase-orders', 'purchase-orders/suggestions', 'transfers', 'dashboard', 'nav-counts',
    'time-records', 'time-records/today', 'reports/sales-summary', 'reports/stores', 'reports/gross-profit', 'reports/inventory-valuation', 'reports/reorder',
    'reports/transfers', 'reports/overrides', 'reports/receivables-aging', 'reports/purchases', 'reports/sales-summary?format=csv',
]);

it('refuses to write to a store the user does not work in', function (string $path, Closure $payload) {
    $this->actingAs(makeManager($this->branch))
        ->postJson("/api/v1/{$path}", ['store_id' => $this->main->id, ...$payload->call($this)])
        ->assertForbidden();

    expect((float) stockOf($this->cement)->qty_on_hand)->toBe(100.0);
})->with([
    'sale' => ['sales', fn (): array => ['customer_id' => Customer::walkIn()->id, 'lines' => [cartLine($this->cement, 1)], 'payment_method' => 'cash', 'amount_received' => 1000]],
    'held sale' => ['held-sales', fn (): array => ['customer_id' => Customer::walkIn()->id, 'lines' => [cartLine($this->cement, 1)]]],
    'adjustment' => ['stock/adjustments', fn (): array => ['product_id' => $this->cement->id, 'mode' => 'delta', 'qty' => -5, 'reason' => 'damaged']],
    'purchase order' => ['purchase-orders', fn (): array => ['supplier_id' => Supplier::factory()->create()->id, 'status' => 'draft', 'lines' => [['product_id' => $this->cement->id, 'qty_ordered' => 1, 'unit_cost' => 1]]]],
    'transfer' => ['transfers', fn (): array => ['to_store_id' => $this->branch->id, 'lines' => [['product_id' => $this->cement->id, 'qty' => 5]]]],
]);

it('keeps time records of other stores out of reach', function () {
    $shift = TimeShift::factory()->worked('yesterday 08:00', 'yesterday 17:00')->create();
    $entry = TimeEntry::query()->sole();
    $this->actingAs(makeManager($this->branch));

    $this->getJson('/api/v1/time-records')->assertOk()->assertJsonCount(0, 'data');
    $this->getJson("/api/v1/time-records/{$entry->id}")->assertForbidden();
    $this->patchJson("/api/v1/time-records/{$entry->id}", ['started_at' => $shift->started_at->addHour()->format('Y-m-d\TH:i'), 'reason' => 'Late'])->assertForbidden();
});

it('takes a PIN approval only in the store it was given for', function () {
    $both = User::factory()->clerk()->inStores($this->main, $this->branch)->create();
    $approval = $this->actingAs($both)->postJson('/api/v1/authorizations', [
        'store_id' => $this->main->id, 'pin' => '1234', 'action' => 'discount_over_limit', 'reason' => 'Regular', 'context' => ['product_id' => $this->cement->id, 'discount_pct' => 14],
    ])->assertCreated()->json('id');
    $sale = ['customer_id' => Customer::walkIn()->id, 'lines' => [cartLine($this->cement, 1, 14)], 'payment_method' => 'cash', 'amount_received' => 1000, 'authorization_ids' => [$approval]];

    $this->postJson('/api/v1/sales', ['store_id' => $this->branch->id, ...$sale])->assertUnprocessable();
});

it('counts a product as low when one store is, although the others have plenty', function () {
    stockOf($this->cement, $this->branch)->update(['reorder_level' => 15]);

    $this->actingAs($this->owner)->getJson('/api/v1/products?view=stock')->assertOk()
        ->assertJsonPath('data.0.qty_on_hand', 110)->assertJsonPath('data.0.stock_status', 'low')->assertJsonPath('meta.counts.low', 1);
    $this->getJson("/api/v1/products?store_id={$this->main->id}")->assertJsonPath('data.0.stock_status', 'in_stock')->assertJsonPath('meta.counts.low', 0);
});

it('says a product is not stocked in a store that never had it', function () {
    Product::factory()->withStock(5)->create(['name' => 'Anchor bolt']);

    $this->actingAs($this->clerk)->getJson('/api/v1/products?search=Anchor')->assertOk()
        ->assertJsonPath('data.0.stock_status', 'not_stocked')->assertJsonPath('meta.counts.out', 0);
});

it('records the store at time in and asks an employee who has two', function () {
    $tap = ['latitude' => 14.6, 'longitude' => 121, 'accuracy_m' => 10];
    $employee = User::factory()->employee()->inStores($this->main, $this->branch)->create();
    $this->actingAs($employee);

    $this->postJson('/api/v1/time-clock/punches', ['type' => 'time_in', ...$tap])->assertUnprocessable()->assertJsonValidationErrors('store_id');
    $this->postJson('/api/v1/time-clock/punches', ['type' => 'time_in', 'store_id' => $this->branch->id, ...$tap])->assertCreated()->assertJsonPath('store.name', 'Antipolo');
    $this->postJson('/api/v1/time-clock/punches', ['type' => 'time_out', ...$tap])->assertCreated()->assertJsonPath('store', null);

    $people = fn (int $storeId): array => $this->actingAs($this->owner)->getJson("/api/v1/time-records/today?store_id={$storeId}")->assertOk()->json('people.*.name');
    expect($people($this->branch->id))->toBe([$employee->name])
        ->and($people($this->main->id))->toBe([]);
});

it('tells people of one store that the company has more', function () {
    $this->actingAs($this->clerk)->getJson('/api/v1/me')
        ->assertOk()
        ->assertJsonPath('has_several_stores', true)
        ->assertJsonPath('stores.*.name', ['Antipolo']);
});
