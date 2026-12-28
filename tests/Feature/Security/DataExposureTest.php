<?php

use App\Jobs\ExportStoreData;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\DataExport;
use App\Models\Lookups\Role;
use App\Models\Product;
use App\Models\Sale;
use App\Models\User;
use App\Services\CsvWriter;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    seedStore();
});

function makeReporter(string ...$more): User
{
    $role = Role::query()->create(['code' => 'reporter', 'name' => 'Reporter']);
    $role->permissions()->sync(['view-reports', 'view-all-stores', ...$more]);

    return User::factory()->create(['role' => 'reporter']);
}

it('sends no costs, profit or balances to people who may only see reports', function () {
    makeStore();
    $cement = Product::factory()->priced(285, 245)->withStock(120)->create();
    sellIn(mainStore(), makeClerk(), $cement, 2);
    $this->actingAs(makeReporter());

    $this->getJson('/api/v1/dashboard')->assertOk()
        ->assertJsonPath('kpis.net_sales', 570)
        ->assertJsonPath('kpis.gross_profit', null)
        ->assertJsonPath('kpis.margin_pct', null)
        ->assertJsonPath('kpis.inventory_value', null)
        ->assertJsonPath('by_store.0.profit', null)
        ->assertJsonPath('by_store.0.stock_value', null);

    foreach (['stores', 'gross-profit', 'inventory-valuation', 'receivables-aging', 'purchases'] as $report) {
        $this->getJson("/api/v1/reports/{$report}")->assertForbidden();
        $this->getJson("/api/v1/reports/{$report}?format=csv")->assertForbidden();
    }

    expect(array_column($this->getJson('/api/v1/reports')->assertOk()->json(), 'key'))->toBe(['sales-summary', 'reorder', 'transfers', 'overrides']);
    expect(array_column($this->getJson('/api/v1/reports/transfers')->assertOk()->json('columns'), 'key'))->not->toContain('missing_value');
});

it('shows every report to people who may see costs', function () {
    makeStore();
    $this->actingAs(makeReporter('view-cost'));

    $this->getJson('/api/v1/reports')->assertOk()->assertJsonCount(9);
    $this->getJson('/api/v1/reports/gross-profit')->assertOk();
});

it('tells who may do what only to people who manage users', function () {
    actingAsClerk();
    $this->getJson('/api/v1/lookups')->assertOk()->assertJsonPath('roles.rows', [])->assertJsonPath('permissions.rows', []);

    actingAsOwner();
    $this->getJson('/api/v1/lookups')->assertOk()->assertJsonCount(3, 'roles.rows');
});

it('does not hand a sale to another cashier who sends its Idempotency-Key', function () {
    $product = Product::factory()->withStock(10)->create();
    $body = ['customer_id' => Customer::walkIn()->id, 'lines' => [cartLine($product, 1)], 'payment_method' => 'cash', 'amount_received' => 999999];

    actingAsClerk();
    $this->withHeader('Idempotency-Key', 'abc-123')->postJson('/api/v1/sales', $body)->assertCreated();

    actingAsClerk();
    $this->withHeader('Idempotency-Key', 'abc-123')->postJson('/api/v1/sales', $body)->assertConflict()->assertJsonMissingPath('number');

    expect(Sale::query()->count())->toBe(1);
});

it('makes formulas harmless in CSV files and leaves numbers alone', function (mixed $value, string $expected) {
    $csv = (new CsvWriter)->row([$value, 'next'])->contents();

    expect(str_getcsv(trim($csv, "\n"), escape: ''))->toBe([$expected, 'next']);
})->with([
    'formula' => ['=HYPERLINK("http://evil.test","Open")', '\'=HYPERLINK("http://evil.test","Open")'],
    'plus' => ['+SUM(A1)', "'+SUM(A1)"],
    'minus' => ['-cmd', "'-cmd"],
    'at' => ['@SUM(A1)', "'@SUM(A1)"],
    'after a space' => [' =1+1', "' =1+1"],
    'after a tab' => ["\t=1+1", "'\t=1+1"],
    'a backslash before a quote starts no new cell' => ['a\",=1+1', 'a\",=1+1'],
    'negative number' => [-12.5, '-12.5'],
    'plain text' => ['Coco Lumber 2×2×12', 'Coco Lumber 2×2×12'],
    'nothing' => [null, ''],
]);

it('keeps a clerk’s formula out of reports and backups', function () {
    actingAsClerk();
    $this->postJson('/api/v1/customers', ['name' => '=HYPERLINK("http://evil.test")', 'type' => 'individual'])->assertCreated();
    $customer = Customer::query()->where('name', 'like', '=%')->sole();
    Sale::factory()->for($customer)->create(['payment_method' => 'account', 'total' => 100, 'balance_due' => 100, 'due_date' => today()]);
    $owner = actingAsOwner();

    $report = $this->get('/api/v1/reports/receivables-aging?format=csv')->assertOk()->getContent();
    expect($report)->toContain('\'=HYPERLINK')->not->toContain("\n\"=HYPERLINK");

    Storage::fake('local');
    $export = DataExport::query()->create(['user_id' => $owner->id, 'status' => 'pending']);
    (new ExportStoreData($export))->handle();
    $zip = new ZipArchive;
    $zip->open(Storage::disk('local')->path($export->refresh()->path));
    expect((string) $zip->getFromName('customers.csv'))->toContain('\'=HYPERLINK')->not->toContain(',"=HYPERLINK');
    $zip->close();
});

it('records every backup download and deletes backups after a week', function () {
    Storage::fake('local');
    $owner = actingAsOwner();
    Storage::disk('local')->put('exports/old.zip', 'old');
    Storage::disk('local')->put('exports/new.zip', 'new');
    $old = DataExport::query()->forceCreate(['user_id' => $owner->id, 'status' => 'done', 'path' => 'exports/old.zip', 'created_at' => now()->subDays(8)]);
    $new = DataExport::query()->forceCreate(['user_id' => $owner->id, 'status' => 'done', 'path' => 'exports/new.zip', 'created_at' => now()->subDays(6)]);

    $this->get("/api/v1/exports/{$new->id}/download")->assertOk();
    expect(AuditLog::query()->where('action', 'export.downloaded')->sole()->user_id)->toBe($owner->id);

    $this->artisan('exports:prune')->assertSuccessful();

    Storage::disk('local')->assertMissing('exports/old.zip')->assertExists('exports/new.zip');
    $this->get("/api/v1/exports/{$old->id}/download")->assertNotFound();
});

it('sends headers that keep answers from being framed, guessed at or cached', function (string $path) {
    actingAsOwner();

    $this->getJson($path)
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('X-Frame-Options', 'DENY')
        ->assertHeader('Content-Security-Policy', "default-src 'none'; frame-ancestors 'none'")
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertHeaderMissing('Strict-Transport-Security');
    $this->getJson('https://localhost'.$path)->assertHeader('Strict-Transport-Security');
})->with(['/api/v1/me', '/api/v1/nothing-here']);
