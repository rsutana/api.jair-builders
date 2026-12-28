<?php

use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\Lookups\DocumentType;
use App\Models\OwnerAuthorization;
use App\Models\Product;
use App\Services\DocumentNumberService;
use Database\Seeders\LookupSeeder;

beforeEach(function () {
    seedStore();
    $this->owner = actingAsOwner();
});

it('lists every lookup with its rows and edit rules', function () {
    $this->getJson('/api/v1/lookups')
        ->assertOk()
        ->assertJsonPath('units.allows_create', true)
        ->assertJsonPath('sale-statuses.allows_create', false)
        ->assertJsonPath('roles.allows_create', false)
        ->assertJsonPath('payment-methods.system_locked_fields', ['behavior'])
        ->assertJsonFragment(['code' => 'ewallet', 'name' => 'GCash / Maya', 'behavior' => 'reference', 'min_reference_length' => 6]);
});

it('lets the owner add a unit and use it on a product', function () {
    $this->postJson('/api/v1/lookups/units', ['name' => 'Cubic meter', 'allows_decimal' => true])
        ->assertCreated()
        ->assertJsonPath('code', 'cubic_meter')
        ->assertJsonPath('is_system', false);

    $product = Product::factory()->create();
    $this->patchJson("/api/v1/products/{$product->id}", ['unit' => 'cubic_meter'])->assertOk()->assertJsonPath('unit', 'cubic_meter');
    $this->patchJson("/api/v1/products/{$product->id}", ['unit' => 'gallon'])->assertJsonValidationErrors(['unit']);
});

it('renames system entries everywhere they are shown', function () {
    $this->patchJson('/api/v1/lookups/payment-methods/ewallet', ['name' => 'GCash'])->assertOk();

    $this->postJson('/api/v1/sales', [
        'customer_id' => Customer::walkIn()->id, 'lines' => [cartLine(Product::factory()->withStock(5)->create(), 1)],
        'payment_method' => 'ewallet', 'payment_reference' => '123456',
    ])->assertCreated()->assertJsonPath('payment_method_label', 'GCash');
});

it('protects system entries: no delete, no behavior change, no turning off fixed lists', function () {
    $this->deleteJson('/api/v1/lookups/payment-methods/cash')->assertUnprocessable();
    $this->patchJson('/api/v1/lookups/payment-methods/cash', ['behavior' => 'reference'])->assertUnprocessable();
    $this->patchJson('/api/v1/lookups/sale-statuses/voided', ['is_active' => false])->assertUnprocessable();
    $this->postJson('/api/v1/lookups/sale-statuses', ['name' => 'Pending'])->assertUnprocessable();
    $this->patchJson('/api/v1/lookups/sale-statuses/voided', ['code' => 'gone'])->assertJsonValidationErrors(['code']);
});

it('refuses to delete an entry that is in use, but deletes an unused one', function () {
    $this->postJson('/api/v1/lookups/units', ['name' => 'Bundle'])->assertCreated();
    Product::factory()->create(['unit' => 'bundle']);
    $this->deleteJson('/api/v1/lookups/units/bundle')->assertUnprocessable();

    $this->postJson('/api/v1/lookups/units', ['name' => 'Pail'])->assertCreated();
    $this->deleteJson('/api/v1/lookups/units/pail')->assertNoContent();
});

it('accepts a new reference-type payment method at the POS with its own minimum', function () {
    $this->postJson('/api/v1/lookups/payment-methods', [
        'name' => 'Bank QR', 'behavior' => 'reference', 'min_reference_length' => 8, 'reference_label' => 'QR reference', 'is_pos' => true, 'is_account_payment' => false,
    ])->assertCreated();
    $line = [cartLine(Product::factory()->withStock(5)->create(), 1)];

    $this->postJson('/api/v1/sales', ['customer_id' => Customer::walkIn()->id, 'lines' => $line, 'payment_method' => 'bank_qr', 'payment_reference' => '1234567'])
        ->assertUnprocessable()->assertJsonValidationErrors(['payment_reference']);
    $this->postJson('/api/v1/sales', ['customer_id' => Customer::walkIn()->id, 'lines' => $line, 'payment_method' => 'bank_qr', 'payment_reference' => '12345678'])
        ->assertCreated()->assertJsonPath('payment_method_label', 'Bank QR');
});

it('turns off a PIN rule through its authorization action', function () {
    $product = Product::factory()->priced(285, 245, 200)->withStock(100)->create();
    $this->actingAs(makeClerk());
    $quote = fn () => $this->postJson('/api/v1/pos/quote', ['customer_id' => Customer::walkIn()->id, 'lines' => [cartLine($product, 1, 10)]]);

    $quote()->assertJsonPath('needs_pin', true);

    $this->actingAs($this->owner)->patchJson('/api/v1/lookups/authorization-actions/discount_over_limit', ['is_pin_required' => false])->assertOk();
    $this->actingAs(makeClerk());
    $quote()->assertJsonPath('needs_pin', false);
});

it('numbers documents with the edited prefix and padding', function () {
    $this->patchJson('/api/v1/lookups/document-types/INV', ['prefix' => 'SI', 'pad_length' => 6])->assertOk();

    expect(app(DocumentNumberService::class)->next(DocumentType::INVOICE, mainStore()))->toBe('SI-MAIN-'.now()->year.'-000001');
});

it('keeps the list editor owner-only', function () {
    actingAsClerk();

    $this->getJson('/api/v1/lookups')->assertOk();
    $this->postJson('/api/v1/lookups/units', ['name' => 'Bundle'])->assertForbidden();
    $this->patchJson('/api/v1/lookups/units/bag', ['name' => 'Sack'])->assertForbidden();
});

it('serves icon, tone and description for choice tiles and lets the owner change them', function () {
    $this->getJson('/api/v1/lookups')
        ->assertJsonFragment(['code' => 'damaged', 'name' => 'Damaged', 'description' => 'Broken or unusable', 'icon' => 'i-lucide-package-x', 'tone' => 'error']);

    $this->patchJson('/api/v1/lookups/adjustment-reasons/expired', ['icon' => 'i-lucide-clock', 'tone' => 'neutral', 'description' => 'Too old to sell'])
        ->assertOk()
        ->assertJsonPath('icon', 'i-lucide-clock')
        ->assertJsonPath('tone', 'neutral');

    $this->patchJson('/api/v1/lookups/adjustment-reasons/expired', ['icon' => '<svg>', 'tone' => 'purple'])
        ->assertJsonValidationErrors(['icon', 'tone']);
});

it('keeps owner edits when the lookup seeder runs again', function () {
    $this->patchJson('/api/v1/lookups/customer-types/business', ['description' => 'Contractors'])->assertOk();

    (new LookupSeeder)->run();

    $this->getJson('/api/v1/lookups')->assertJsonFragment(['code' => 'business', 'description' => 'Contractors']);
});

it('saves a new order for a whole list and puts a later addition last', function () {
    $before = array_column($this->getJson('/api/v1/lookups')->json('units.rows'), 'code');
    $after = [array_pop($before), ...$before];

    $this->putJson('/api/v1/lookups/units/order', ['codes' => $after])
        ->assertOk()
        ->assertJsonPath('0.code', $after[0])
        ->assertJsonPath('0.sort_order', 1);
    $this->postJson('/api/v1/lookups/units', ['name' => 'Pail'])->assertCreated();

    expect(array_column($this->getJson('/api/v1/lookups')->json('units.rows'), 'code'))->toBe([...$after, 'pail'])
        ->and(AuditLog::query()->where('action', 'lookup.units.reordered')->sole()->new_values)->toBe(['order' => $after]);
});

it('refuses an order that misses, repeats or invents entries', function (Closure $change) {
    $codes = array_column($this->getJson('/api/v1/lookups')->json('customer-types.rows'), 'code');

    $this->putJson('/api/v1/lookups/customer-types/order', ['codes' => $change($codes)])->assertUnprocessable();

    expect(array_column($this->getJson('/api/v1/lookups')->json('customer-types.rows'), 'code'))->toBe($codes);
})->with([
    'missing' => [fn (array $codes): array => array_slice(array_reverse($codes), 1)],
    'repeated' => [fn (array $codes): array => [...array_slice(array_reverse($codes), 1), $codes[1]]],
    'unknown' => [fn (array $codes): array => ['nope', ...array_slice($codes, 1)]],
    'empty' => [fn (array $codes): array => []],
]);

it('orders lists of fixed entries too, but not roles, and only for the owner', function () {
    $codes = array_reverse(array_column($this->getJson('/api/v1/lookups')->json('sale-statuses.rows'), 'code'));

    $this->putJson('/api/v1/lookups/sale-statuses/order', ['codes' => $codes])->assertOk()->assertJsonPath('0.code', $codes[0]);
    $this->putJson('/api/v1/lookups/roles/order', ['codes' => ['clerk', 'owner']])->assertUnprocessable();

    actingAsClerk();
    $this->putJson('/api/v1/lookups/sale-statuses/order', ['codes' => $codes])->assertForbidden();
});

it('offers override reasons with their look and lets the owner add, change and delete them', function () {
    $this->getJson('/api/v1/lookups')
        ->assertJsonPath('override-reasons.allows_create', true)
        ->assertJsonPath('override-reasons.rows.1', [
            'code' => 'price_match', 'name' => 'Price match', 'description' => 'Same price as another store',
            'icon' => 'i-lucide-scale', 'tone' => 'success', 'sort_order' => 2, 'is_active' => true, 'is_system' => false,
        ]);

    $this->postJson('/api/v1/lookups/override-reasons', ['name' => 'Employee purchase', 'icon' => 'i-lucide-user', 'tone' => 'neutral'])
        ->assertCreated()->assertJsonPath('code', 'employee_purchase');
    $this->patchJson('/api/v1/lookups/override-reasons/employee_purchase', ['name' => 'Staff purchase', 'is_active' => false])
        ->assertOk()->assertJsonPath('name', 'Staff purchase');
    $this->deleteJson('/api/v1/lookups/override-reasons/employee_purchase')->assertNoContent();
});

it('keeps the logged reason of an approval when the reason is deleted', function () {
    $this->actingAs(makeClerk())->postJson('/api/v1/authorizations', [
        'pin' => '1234', 'action' => 'discount_over_limit', 'reason' => 'Price match',
        'context' => ['product_id' => Product::factory()->create()->id, 'discount_pct' => 10],
    ])->assertCreated();

    $this->actingAs($this->owner)->deleteJson('/api/v1/lookups/override-reasons/price_match')->assertNoContent();

    expect(OwnerAuthorization::query()->sole()->reason)->toBe('Price match');
});

it('shortens the code of a long name to what the column holds', function () {
    $code = $this->postJson('/api/v1/lookups/override-reasons', ['name' => 'Regular customer asked for the same price as last time'])
        ->assertCreated()->json('code');

    expect($code)->toBe('regular_customer_asked_for_the_same_pric');
});
