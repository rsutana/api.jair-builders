<?php

use App\Models\Category;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Sale;

beforeEach(function () {
    seedStore();
    $this->owner = actingAsOwner();
    $this->cement = Product::factory()->for(Category::factory()->state(['name' => 'Cement & masonry']))->priced(285, 245)->withStock(120)->create(['name' => 'Portland Cement', 'reorder_level' => 50]);
    $this->lumber = Product::factory()->priced(120, 95)->withStock(8)->create(['name' => 'Coco Lumber', 'reorder_level' => 20, 'max_stock' => 80]);

    $sale = fn (array $lines, string $method = 'cash', array $extra = []) => Sale::query()->findOrFail($this->postJson('/api/v1/sales', [
        'customer_id' => Customer::walkIn()->id, 'lines' => $lines, 'payment_method' => $method, 'amount_received' => 100000, ...$extra,
    ])->assertCreated()->json('id'));

    $this->first = $sale([cartLine($this->cement, 10)]);
    $sale([cartLine($this->lumber, 2)], 'ewallet', ['payment_reference' => '123456']);
});

it('summarises today on the dashboard', function () {
    $this->getJson('/api/v1/dashboard?range=today')
        ->assertOk()
        ->assertJsonPath('kpis.net_sales', 3090)
        ->assertJsonPath('kpis.sales_count', 2)
        ->assertJsonPath('kpis.gross_profit', 3090 - 2450 - 190)
        ->assertJsonPath('kpis.low_count', 1)
        ->assertJsonPath('daily.6.net', 3090)
        ->assertJsonPath('daily.6.is_today', true)
        ->assertJsonPath('reorder.0.name', 'Coco Lumber')
        ->assertJsonPath('collected_today.rows.0.amount', 3192)
        ->assertJsonPath('collected_today.total', 3460.8)
        ->assertJsonPath('top_sellers.0.name', 'Portland Cement');
});

it('links stock that needs attention to the exact stock view', function () {
    $this->cement->update(['qty_damaged' => 2]);
    $this->postJson('/api/v1/sales', [
        'customer_id' => Customer::walkIn()->id, 'lines' => [cartLine($this->lumber, 7)], 'payment_method' => 'cash', 'amount_received' => 1000, 'override_reason' => 'Stock count is wrong',
    ])->assertCreated();

    $links = collect($this->getJson('/api/v1/dashboard')->assertOk()->json('attention'))->pluck('link', 'tag');

    expect($links['Damaged'])->toBe('/stock/damaged')
        ->and($links['Count'])->toBe('/stock/onhand?sort=qty_on_hand');
});

it('takes returns and voids out of net sales', function () {
    $this->postJson("/api/v1/sales/{$this->first->id}/returns", [
        'reason' => 'Over-ordered', 'refund_method' => 'cash', 'lines' => [['sale_line_id' => $this->first->lines()->value('id'), 'qty_good' => 2]],
    ])->assertCreated();

    $this->getJson('/api/v1/dashboard')->assertJsonPath('kpis.net_sales', 3090 - 570);
});

it('builds every report and exports CSV', function (string $key) {
    $this->getJson("/api/v1/reports/{$key}?period=week")
        ->assertOk()
        ->assertJsonStructure(['key', 'title', 'group', 'period_label', 'description', 'columns', 'rows', 'kpis' => ['*' => ['label', 'value', 'type', 'icon', 'tone']], 'note']);

    $this->get("/api/v1/reports/{$key}?period=mtd&format=csv")
        ->assertOk()
        ->assertHeader('content-type', 'text/csv; charset=UTF-8');
})->with(['sales-summary', 'gross-profit', 'inventory-valuation', 'reorder', 'overrides', 'receivables-aging', 'purchases']);

it('agrees with the dashboard on net sales and gross profit', function () {
    $summary = $this->getJson('/api/v1/reports/sales-summary?period=week')->json('totals');
    $profit = $this->getJson('/api/v1/reports/gross-profit?period=week')->json('totals');

    expect($summary['net'])->toEqual(3090)
        ->and($summary['sales'])->toEqual(2)
        ->and($profit['profit'])->toEqual(450);
});

it('rejects unknown reports, bad ranges and clerks', function () {
    $this->getJson('/api/v1/reports/payroll')->assertUnprocessable();
    $this->getJson('/api/v1/reports/sales-summary?period=custom&from=2026-02-01&to=2026-01-01')->assertUnprocessable();

    actingAsClerk();
    $this->getJson('/api/v1/dashboard')->assertForbidden();
    $this->getJson('/api/v1/reports/sales-summary')->assertForbidden();
});

it('names the document each override was used on', function () {
    $this->actingAs(makeClerk());
    $pricey = $this->cement;
    $ids = collect(['discount_over_limit', 'below_min_price'])->map(fn (string $action) => $this->postJson('/api/v1/authorizations', [
        'pin' => '1234', 'action' => $action, 'reason' => 'Price match', 'context' => ['product_id' => $pricey->id, 'discount_pct' => 15],
    ])->json('id'))->all();
    $number = $this->postJson('/api/v1/sales', [
        'customer_id' => Customer::walkIn()->id, 'lines' => [cartLine($pricey, 1, 15)], 'payment_method' => 'cash', 'amount_received' => 1000, 'authorization_ids' => $ids,
    ])->assertCreated()->json('number');

    $this->actingAs($this->owner);
    $this->getJson('/api/v1/reports/overrides?period=today')->assertJsonPath('rows.0.document', $number);
});

it('lists the report library with an icon for each report', function () {
    $this->getJson('/api/v1/reports')
        ->assertOk()
        ->assertJsonCount(7)
        ->assertJsonPath('0', ['key' => 'sales-summary', 'group' => 'Sales', 'title' => 'Sales summary', 'periodic' => true, 'icon' => 'i-lucide-receipt-text'])
        ->assertJsonStructure(['*' => ['key', 'group', 'title', 'periodic', 'icon']]);
});
