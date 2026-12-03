<?php

use App\Enums\AuthorizationAction;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Sale;
use App\Services\OwnerAuthorizationService;

beforeEach(function () {
    seedStore();
    $this->owner = makeOwner(['name' => 'Ana Reyes']);
    $this->clerk = actingAsClerk();
    $this->paint = Product::factory()->priced(620, 520)->withStock(18)->create(['name' => 'Latex Paint']);
    $this->nails = Product::factory()->decimal()->priced(85, 68)->withStock(96.5)->create(['name' => 'Nails']);

    $this->sale = Sale::query()->findOrFail($this->postJson('/api/v1/sales', [
        'customer_id' => Customer::walkIn()->id,
        'lines' => [cartLine($this->paint, 3), cartLine($this->nails, 2.5)],
        'payment_method' => 'cash', 'amount_received' => 3000,
    ])->assertCreated()->json('id'));
});

function pin(string $action, array $context, ?float $amount = null): int
{
    return app(OwnerAuthorizationService::class)
        ->authorizeWithPin(test()->clerk, '1234', AuthorizationAction::from($action), 'Customer cancelled', $context, $amount)->id;
}

it('voids a same-day sale with the Owner PIN and puts the stock back', function () {
    $this->postJson("/api/v1/sales/{$this->sale->id}/void", ['reason' => 'Customer cancelled'])
        ->assertUnprocessable()
        ->assertJsonPath('required_authorizations.0.action', 'void');

    $this->postJson("/api/v1/sales/{$this->sale->id}/void", ['reason' => 'Customer cancelled', 'authorization_ids' => [pin('void', ['sale_id' => $this->sale->id])]])
        ->assertOk()
        ->assertJsonPath('data.status', 'voided')
        ->assertJsonPath('data.display_status', 'voided')
        ->assertJsonPath('number', 'VOID-'.now()->year.'-00001');

    expect((float) $this->paint->fresh()->qty_on_hand)->toBe(18.0)
        ->and((float) $this->nails->fresh()->qty_on_hand)->toBe(96.5);
});

it('does not let a clerk void an older sale or anyone void twice', function () {
    $this->sale->forceFill(['created_at' => now()->subDay()])->save();

    $this->postJson("/api/v1/sales/{$this->sale->id}/void", ['reason' => 'x'])->assertForbidden();

    $this->actingAs($this->owner);
    $this->postJson("/api/v1/sales/{$this->sale->id}/void", ['reason' => 'Duplicate sale'])->assertOk();
    $this->postJson("/api/v1/sales/{$this->sale->id}/void", ['reason' => 'Duplicate sale'])->assertUnprocessable();
});

it('returns good and damaged items to the right buckets and refunds what was paid', function () {
    $paintLine = $this->sale->lines()->where('product_id', $this->paint->id)->value('id');

    $this->postJson("/api/v1/sales/{$this->sale->id}/returns", [
        'reason' => 'Damaged on handling', 'refund_method' => 'cash', 'preview' => true,
        'lines' => [['sale_line_id' => $paintLine, 'qty_good' => 1, 'qty_damaged' => 1]],
    ])
        ->assertOk()
        ->assertJsonPath('refund_total', 1388.8)
        ->assertJsonPath('needs_pin', true);

    $this->postJson("/api/v1/sales/{$this->sale->id}/returns", [
        'reason' => 'Damaged on handling', 'refund_method' => 'cash',
        'lines' => [['sale_line_id' => $paintLine, 'qty_good' => 1, 'qty_damaged' => 1]],
        'authorization_ids' => [pin('refund', ['sale_id' => $this->sale->id, 'amount' => 1388.8])],
    ])
        ->assertCreated()
        ->assertJsonPath('data.refund_total', 1388.8)
        ->assertJsonPath('number', 'RET-'.now()->year.'-00001')
        ->assertJsonPath('sale.display_status', 'partly_returned')
        ->assertJsonPath('sale.can_void', false);

    $paint = $this->paint->fresh();
    expect((float) $paint->qty_on_hand)->toBe(16.0)
        ->and((float) $paint->qty_damaged)->toBe(1.0);
});

it('will not return more than was sold, or nothing at all', function () {
    $paintLine = $this->sale->lines()->where('product_id', $this->paint->id)->value('id');
    $this->actingAs($this->owner);

    $this->postJson("/api/v1/sales/{$this->sale->id}/returns", [
        'reason' => 'Over-ordered', 'refund_method' => 'cash', 'lines' => [['sale_line_id' => $paintLine, 'qty_good' => 3, 'qty_damaged' => 1]],
    ])->assertUnprocessable();

    $this->postJson("/api/v1/sales/{$this->sale->id}/returns", [
        'reason' => 'Over-ordered', 'refund_method' => 'cash', 'lines' => [['sale_line_id' => $paintLine, 'qty_good' => 0]],
    ])->assertUnprocessable();
});

it('credits a charge sale balance when refunding to the account', function () {
    $this->actingAs($this->owner);
    $green = Customer::factory()->withCredit(50000, 30)->create();
    $sale = Sale::query()->findOrFail($this->postJson('/api/v1/sales', [
        'customer_id' => $green->id, 'lines' => [cartLine($this->paint, 2)], 'payment_method' => 'account',
    ])->json('id'));

    $this->postJson("/api/v1/sales/{$sale->id}/returns", [
        'reason' => 'Wrong item', 'refund_method' => 'credit',
        'lines' => [['sale_line_id' => $sale->lines()->value('id'), 'qty_good' => 1]],
    ])->assertCreated()->assertJsonPath('sale.balance_due', 694.4);
});

it('asks for the late-return approval after the return window', function () {
    $this->actingAs($this->owner);
    $this->sale->forceFill(['created_at' => now()->subDays(10)])->save();
    $this->actingAs($this->clerk);
    $this->sale->update(['cashier_id' => $this->clerk->id]);

    $this->postJson("/api/v1/sales/{$this->sale->id}/returns", [
        'reason' => 'Defective', 'refund_method' => 'cash', 'preview' => true,
        'lines' => [['sale_line_id' => $this->sale->lines()->value('id'), 'qty_good' => 1]],
    ])->assertJsonPath('required_authorizations.1.action', 'late_return');
});

it('holds a cart, reserving its stock until it is resumed', function () {
    $held = $this->postJson('/api/v1/held-sales', ['customer_id' => Customer::walkIn()->id, 'lines' => [cartLine($this->paint, 5)]])
        ->assertCreated()
        ->assertJsonPath('number', 'HLD-'.now()->year.'-00001')
        ->json('id');

    expect($this->paint->fresh()->availableQty())->toBe(10.0);
    $this->getJson('/api/v1/held-sales')->assertJsonCount(1);

    $this->postJson("/api/v1/held-sales/{$held}/resume")
        ->assertOk()
        ->assertJsonPath('lines.0.qty', 5);

    expect($this->paint->fresh()->availableQty())->toBe(15.0);
    $this->getJson('/api/v1/held-sales')->assertJsonCount(0);
    $this->postJson("/api/v1/held-sales/{$held}/resume")->assertStatus(410);
});

it('releases every held sale at the end of the day', function () {
    $this->postJson('/api/v1/held-sales', ['customer_id' => Customer::walkIn()->id, 'lines' => [cartLine($this->paint, 5)]])->assertCreated();

    $this->artisan('pos:release-held-sales')->assertSuccessful();

    expect((float) $this->paint->fresh()->qty_reserved)->toBe(0.0);
});
