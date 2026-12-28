<?php

use App\Models\Customer;
use App\Models\OwnerAuthorization;
use App\Models\Product;
use App\Models\Sale;
use App\Models\StockMovement;

beforeEach(function () {
    seedStore();
    $this->owner = makeOwner(['name' => 'Ana Reyes']);
    $this->clerk = actingAsClerk(['name' => 'Liza Santos']);
    $this->walkIn = Customer::walkIn();
    $this->cement = Product::factory()->priced(285, 245, 265)->wholesale(275, 20)->withStock(100)->create(['name' => 'Portland Cement']);
    $this->tape = Product::factory()->priced(20, 13, 18)->withStock(140)->create(['name' => 'Teflon Tape']);
});

function cashSale(array $lines, float $received, array $extra = []): array
{
    return ['customer_id' => test()->walkIn->id, 'lines' => $lines, 'payment_method' => 'cash', 'amount_received' => $received, ...$extra];
}

it('quotes the cart on the server', function () {
    $this->postJson('/api/v1/pos/quote', ['customer_id' => $this->walkIn->id, 'lines' => [cartLine($this->cement, 10), cartLine($this->tape, 2)]])
        ->assertOk()
        ->assertJsonPath('subtotal', 2890)
        ->assertJsonPath('vat_total', 346.8)
        ->assertJsonPath('total', 3236.8)
        ->assertJsonPath('needs_pin', false)
        ->assertJsonPath('lines.0.unit_price', 285)
        ->assertJsonPath('customer.name', 'Walk-in Customer');
});

it('completes a cash sale, records change and takes the stock out', function () {
    $this->postJson('/api/v1/sales', cashSale([cartLine($this->cement, 10)], 3200))
        ->assertCreated()
        ->assertJsonPath('number', 'INV-MAIN-'.now()->year.'-00001')
        ->assertJsonPath('total', 3192)
        ->assertJsonPath('change_due', 8)
        ->assertJsonPath('display_status', 'paid')
        ->assertJsonPath('cashier.name', 'Liza Santos')
        ->assertJsonPath('lines.0.qty_on_hand_after', 90);

    $sale = Sale::query()->sole();
    expect((float) $sale->cost_total)->toBe(2450.0)
        ->and(StockMovement::query()->where('reference_number', $sale->number)->sole()->qty_change)->toEqual('-10.000');
});

it('does not post the same sale twice for one Idempotency-Key', function () {
    $payload = cashSale([cartLine($this->cement, 1)], 500);

    $this->withHeader('Idempotency-Key', 'abc-123')->postJson('/api/v1/sales', $payload)->assertCreated();
    $this->withHeader('Idempotency-Key', 'abc-123')->postJson('/api/v1/sales', $payload)->assertOk();

    expect(Sale::query()->count())->toBe(1)
        ->and((float) stockOf($this->cement)->qty_on_hand)->toBe(99.0);
});

it('refuses short cash and missing e-wallet or card references', function (array $payload, string $field) {
    $this->postJson('/api/v1/sales', ['customer_id' => $this->walkIn->id, 'lines' => [cartLine($this->cement, 1)], ...$payload])
        ->assertUnprocessable()
        ->assertJsonValidationErrors([$field]);

    expect(Sale::query()->count())->toBe(0)
        ->and((float) stockOf($this->cement)->qty_on_hand)->toBe(100.0);
})->with([
    'short cash' => [['payment_method' => 'cash', 'amount_received' => 100], 'amount_received'],
    'no cash' => [['payment_method' => 'cash'], 'amount_received'],
    'short e-wallet ref' => [['payment_method' => 'ewallet', 'payment_reference' => '12345'], 'payment_reference'],
    'short card code' => [['payment_method' => 'card', 'payment_reference' => '123'], 'payment_reference'],
]);

it('takes e-wallet and card payments with their reference', function () {
    $this->postJson('/api/v1/sales', ['customer_id' => $this->walkIn->id, 'lines' => [cartLine($this->tape, 1)], 'payment_method' => 'ewallet', 'payment_reference' => '448120'])
        ->assertCreated()
        ->assertJsonPath('payment_reference', '448120')
        ->assertJsonPath('payment_method_label', 'GCash / Maya');
});

it('charges to an account within the credit limit with a due date from the terms', function () {
    $green = Customer::factory()->withCredit(50000, 30)->create();

    $this->postJson('/api/v1/sales', ['customer_id' => $green->id, 'lines' => [cartLine($this->cement, 20)], 'payment_method' => 'account'])
        ->assertCreated()
        ->assertJsonPath('balance_due', 6160)
        ->assertJsonPath('due_date', today()->addDays(30)->toDateString())
        ->assertJsonPath('display_status', 'on_account');
});

it('refuses to charge beyond the available credit or to a customer without credit', function () {
    $dmc = Customer::factory()->withCredit(1000, 15)->create();
    Sale::factory()->for($dmc)->create(['balance_due' => 900, 'total' => 900, 'payment_method' => 'account']);

    $this->postJson('/api/v1/sales', ['customer_id' => $dmc->id, 'lines' => [cartLine($this->tape, 5)], 'payment_method' => 'account'])
        ->assertUnprocessable()
        ->assertJsonPath('message', fn (string $message) => str_contains($message, 'can charge only ₱100.00'));

    $this->postJson('/api/v1/sales', ['customer_id' => $this->walkIn->id, 'lines' => [cartLine($this->tape, 1)], 'payment_method' => 'account'])
        ->assertUnprocessable();
});

it('makes a clerk get the Owner PIN for a big discount and accepts the sale once authorized', function () {
    $payload = cashSale([cartLine($this->cement, 10, 10)], 5000);

    $this->postJson('/api/v1/pos/quote', ['customer_id' => $this->walkIn->id, 'lines' => [cartLine($this->cement, 10, 10)]])
        ->assertJsonPath('needs_pin', true)
        ->assertJsonPath('required_authorizations.0.action', 'discount_over_limit');

    $this->postJson('/api/v1/sales', $payload)
        ->assertUnprocessable()
        ->assertJsonPath('required_authorizations.0.action', 'discount_over_limit');

    $ids = collect(['discount_over_limit', 'below_min_price'])->map(fn (string $action) => $this->postJson('/api/v1/authorizations', [
        'pin' => '1234', 'action' => $action, 'reason' => 'Bulk or regular buyer',
        'context' => ['product_id' => $this->cement->id, 'discount_pct' => 10],
    ])->assertCreated()->json('id'))->all();

    $this->postJson('/api/v1/sales', [...$payload, 'authorization_ids' => [$ids[0]]])
        ->assertUnprocessable()
        ->assertJsonPath('errors.authorizations.0', fn (string $m) => str_contains($m, 'below the minimum price'));

    $this->postJson('/api/v1/sales', [...$payload, 'authorization_ids' => $ids])
        ->assertCreated()
        ->assertJsonPath('discount_total', 285);

    expect(OwnerAuthorization::query()->whereNotNull('used_at')->pluck('used_for_id')->unique()->all())->toBe([Sale::query()->sole()->id]);
});

it('lets an owner override on their own and logs it', function () {
    $this->actingAs($this->owner);

    $this->postJson('/api/v1/sales', cashSale([cartLine($this->cement, 101)], 40000, ['override_reason' => 'Stock count is wrong']))
        ->assertCreated()
        ->assertJsonPath('lines.0.is_over_stock', true)
        ->assertJsonPath('lines.0.qty_on_hand_after', -1);

    $auth = OwnerAuthorization::query()->sole();
    expect($auth->action)->toBe('over_stock')->and($auth->reason)->toBe('Stock count is wrong');
});

it('never sells below zero when the policy blocks it', function () {
    seedSettings(['negative_stock_policy' => 'block']);
    $this->actingAs($this->owner);

    $this->postJson('/api/v1/sales', cashSale([cartLine($this->cement, 101)], 40000))->assertUnprocessable();
    expect(Sale::query()->count())->toBe(0);
});

it('validates the cart shape', function () {
    $this->postJson('/api/v1/sales', ['customer_id' => $this->walkIn->id, 'lines' => [], 'payment_method' => 'bitcoin'])
        ->assertJsonValidationErrors(['lines', 'payment_method']);

    $this->postJson('/api/v1/sales', cashSale([cartLine($this->cement, 1), cartLine($this->cement, 2)], 1000))
        ->assertJsonValidationErrors(['lines.0.product_id']);
});

it('shows clerks only their own sales, owners all', function () {
    Sale::factory()->create(['cashier_id' => $this->owner->id]);
    $own = Sale::factory()->create(['cashier_id' => $this->clerk->id]);

    $this->getJson('/api/v1/sales')->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $own->id);
    $this->getJson('/api/v1/sales/'.Sale::query()->where('cashier_id', $this->owner->id)->value('id'))->assertForbidden();

    $this->actingAs($this->owner);
    $this->getJson('/api/v1/sales')->assertJsonCount(2, 'data');
});

it('filters sales by day and finds by number', function () {
    Sale::factory()->create(['cashier_id' => $this->clerk->id, 'created_at' => now()->subDay(), 'number' => 'INV-2026-00377']);
    Sale::factory()->create(['cashier_id' => $this->clerk->id]);

    $this->getJson('/api/v1/sales?period=today')->assertJsonCount(1, 'data');
    $this->getJson('/api/v1/sales?period=yesterday')->assertJsonCount(1, 'data');
    $this->getJson('/api/v1/sales?search=00377')->assertJsonCount(1, 'data');
});

it('filters sales by the current calendar month', function () {
    $this->travelTo(now()->setDate(2026, 5, 20)->setTime(10, 0));
    Sale::factory()->create(['cashier_id' => $this->clerk->id, 'created_at' => '2026-04-30 18:00:00']);
    $first = Sale::factory()->create(['cashier_id' => $this->clerk->id, 'created_at' => '2026-05-01 08:00:00']);

    $this->getJson('/api/v1/sales?period=month')->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $first->id);
});

it('filters sales by picked days, first and last included', function () {
    [, $first, $last] = collect(['2026-05-03 23:59:59', '2026-05-04 00:00:00', '2026-05-06 23:59:59', '2026-05-07 00:00:00'])
        ->map(fn (string $at) => Sale::factory()->create(['cashier_id' => $this->clerk->id, 'created_at' => $at]));
    Sale::factory()->create(['cashier_id' => $this->owner->id, 'created_at' => '2026-05-05 09:00:00']);

    $this->getJson('/api/v1/sales?period=custom&from=2026-05-04&to=2026-05-06')
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.*.id', [$last->id, $first->id]);

    $this->actingAs($this->owner);
    $this->getJson('/api/v1/sales?period=custom&from=2026-05-04&to=2026-05-06')->assertJsonCount(3, 'data');
});

it('needs both days of a custom range, in order', function () {
    $this->getJson('/api/v1/sales?period=custom')->assertJsonValidationErrors(['from', 'to']);
    $this->getJson('/api/v1/sales?period=custom&from=2026-05-06&to=2026-05-04')->assertJsonValidationErrors(['to']);
});
