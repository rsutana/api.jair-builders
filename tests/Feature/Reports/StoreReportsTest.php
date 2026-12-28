<?php

use App\Models\Customer;
use App\Models\Product;
use App\Models\Sale;
use App\Models\StockTransfer;

beforeEach(function () {
    seedStore();
    $this->main = mainStore();
    $this->owner = actingAsOwner();
    $this->report = fn (string $key, ?int $storeId = null): array => $this->getJson("/api/v1/reports/{$key}?period=today".($storeId ? "&store_id={$storeId}" : ''))->assertOk()->json();
});

it('adds the stores up under All stores', function () {
    $branch = makeStore();
    $cement = Product::factory()->priced(285, 245)->withStock(100)->withStock(20, store: $branch)->create();
    sellIn($this->main, $this->owner, $cement, 2);
    sellIn($branch, $this->owner, $cement, 3);

    foreach (['sales-summary' => 'net', 'gross-profit' => 'profit', 'inventory-valuation' => 'value', 'stores' => 'net'] as $key => $figure) {
        [$all, $main, $other] = [($this->report)($key), ($this->report)($key, $this->main->id), ($this->report)($key, $branch->id)];
        expect($main['totals'][$figure])->toBeGreaterThan(0)
            ->and($other['totals'][$figure])->toBeGreaterThan(0)
            ->and(round($main['totals'][$figure] + $other['totals'][$figure], 2))->toEqual($all['totals'][$figure])
            ->and([$all['store'], $other['store']])->toBe(['All stores', 'Antipolo']);
    }

    $dashboard = $this->getJson('/api/v1/dashboard')->assertOk();
    expect($dashboard->json('by_store.*.net'))->toEqual([570, 855])
        ->and($dashboard->json('kpis.net_sales'))->toEqual(1425)
        ->and($this->getJson("/api/v1/dashboard?store_id={$branch->id}")->json('kpis.net_sales'))->toEqual(855);
});

it('names the store in reports that list single records, only when there are several', function () {
    $columns = fn (): array => array_column(($this->report)('reorder')['columns'], 'key');
    Product::factory()->withStock(2, reorder: 10)->create();
    expect($columns())->not->toContain('store');

    makeStore();
    expect($columns())->toContain('store');
});

it('counts a transfer on its way as on order in the store that gets it', function () {
    $branch = makeStore();
    $cement = Product::factory()->priced(285, 245)->withStock(100)->withStock(2, reorder: 10, max: 50, store: $branch)->create();
    $this->postJson('/api/v1/transfers', ['store_id' => $this->main->id, 'to_store_id' => $branch->id, 'lines' => [['product_id' => $cement->id, 'qty' => 30]]])->assertCreated();

    $row = ($this->report)('reorder', $branch->id)['rows'][0];
    expect($row['on_order'])->toEqual(30)->and($row['suggested'])->toEqual(18);

    $valuation = ($this->report)('inventory-valuation');
    expect($valuation['totals']['value'])->toEqual(72 * 245)
        ->and(collect($valuation['kpis'])->firstWhere('label', 'On the way here')['value'])->toEqual(30 * 245);
    $this->getJson("/api/v1/nav-counts?store_id={$branch->id}")->assertJsonPath('transfers', 1);
});

it('reports what went missing between stores', function () {
    $branch = makeStore();
    $cement = Product::factory()->priced(285, 245)->withStock(100)->create();
    $this->postJson('/api/v1/transfers', ['store_id' => $this->main->id, 'to_store_id' => $branch->id, 'lines' => [['product_id' => $cement->id, 'qty' => 10]]]);
    $transfer = StockTransfer::query()->sole();
    $this->postJson("/api/v1/transfers/{$transfer->id}/receive", ['note' => 'Lost', 'lines' => [['line_id' => $transfer->lines()->value('id'), 'qty_good' => 7, 'qty_damaged' => 1]]])->assertOk();

    expect(($this->report)('transfers'))->rows->{0}->qty_missing->toEqual(2)->totals->missing_value->toEqual(490);
    expect($this->getJson('/api/v1/dashboard')->json('attention.*.tag'))->toContain('Missing');
});

it('shows what customers owe to one store', function () {
    $branch = makeStore();
    $customer = Customer::factory()->withCredit(50000)->create();
    Sale::factory()->for($customer)->create(['payment_method' => 'account', 'balance_due' => 1000]);
    Sale::factory()->for($customer)->create(['payment_method' => 'account', 'balance_due' => 300, 'store_id' => $branch->id]);

    expect(($this->report)('receivables-aging')['totals']['total'])->toEqual(1300)
        ->and(($this->report)('receivables-aging', $branch->id)['totals']['total'])->toEqual(300);
});

it('leaves the store reports out while there is one store', function () {
    expect($this->getJson('/api/v1/reports')->json('*.key'))->not->toContain('stores', 'transfers')
        ->and(($this->report)('sales-summary')['store'])->toBeNull();
    makeStore();
    expect($this->getJson('/api/v1/reports')->json('*.key'))->toContain('stores', 'transfers');
});
