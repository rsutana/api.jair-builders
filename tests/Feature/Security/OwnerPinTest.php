<?php

use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\OwnerAuthorization;
use App\Models\Product;

beforeEach(function () {
    seedStore();
    makeOwner();
    $this->clerk = actingAsClerk();
    $this->product = Product::factory()->priced(1000, 500, 600)->withStock(10)->create();
});

function tryPin(string $pin, array $body = [])
{
    return test()->postJson('/api/v1/authorizations', [
        'pin' => $pin, 'action' => 'discount_over_limit', 'reason' => 'Regular', 'context' => ['product_id' => test()->product->id, 'discount_pct' => 50], ...$body,
    ]);
}

it('locks the PIN pad until tomorrow after 15 wrong PINs in a day', function () {
    $this->travelTo(today()->setTime(9, 0));

    foreach (range(1, 15) as $attempt) {
        tryPin('0000');

        if ($attempt % 3 === 0) {
            $this->travel(6)->minutes();
        }
    }

    tryPin('1234')->assertStatus(423)->assertJsonPath('message', 'Too many wrong PINs today. The PIN pad is locked until tomorrow.');
    expect(AuditLog::query()->where('action', 'authorization.pin_locked')->where('user_id', $this->clerk->id)->count())->toBe(5);

    $this->travelTo(today()->addDay()->setTime(8, 0));
    tryPin('1234')->assertCreated();
});

it('logs the real discount of the sale, not the one the browser named', function () {
    $id = tryPin('1234', ['amount' => 1])->assertCreated()->json('id');

    $this->postJson('/api/v1/sales', [
        'customer_id' => Customer::walkIn()->id, 'lines' => [cartLine($this->product, 1, 20)], 'payment_method' => 'cash', 'amount_received' => 5000, 'authorization_ids' => [$id],
    ])->assertCreated();

    $used = OwnerAuthorization::query()->findOrFail($id);
    expect((float) $used->amount)->toBe(200.0)
        ->and($used->context['discount_pct'])->toEqual(20)
        ->and($used->context['approved']['discount_pct'])->toEqual(50);
});
