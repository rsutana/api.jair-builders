<?php

use App\Models\Product;
use App\Models\StockMovement;
use App\Models\StockTransfer;
use App\Models\User;

beforeEach(function () {
    seedStore();
    $this->main = mainStore();
    $this->branch = makeStore();
    $this->sender = makeManager($this->main);
    $this->receiver = makeManager($this->branch);
    $this->cement = Product::factory()->priced(285, 245)->withStock(100, reserved: 10)->create(['name' => 'Portland Cement']);
    $this->send = fn (float|int $qty) => $this->actingAs($this->sender)->postJson('/api/v1/transfers', ['to_store_id' => $this->branch->id, 'lines' => [['product_id' => $this->cement->id, 'qty' => $qty]]]);
    $this->receive = fn (StockTransfer $transfer, float|int $good, float|int $damaged = 0, ?string $note = null) => $this->actingAs($this->receiver)
        ->postJson("/api/v1/transfers/{$transfer->id}/receive", ['note' => $note, 'lines' => [['line_id' => $transfer->lines()->value('id'), 'qty_good' => $good, 'qty_damaged' => $damaged]]]);
});

it('takes stock out when sent and puts in what was counted on arrival', function () {
    ($this->send)(40)->assertCreated()->assertJsonPath('number', 'TRF-MAIN-'.now()->year.'-00001')->assertJsonPath('data.can_receive', false)->assertJsonPath('data.can_cancel', true);
    expect((float) stockOf($this->cement)->qty_on_hand)->toBe(60.0)
        ->and((float) stockOf($this->cement, $this->branch)->qty_on_hand)->toBe(0.0);

    $transfer = StockTransfer::query()->sole();
    ($this->receive)($transfer, 35, 3)->assertUnprocessable()->assertJsonValidationErrors('note');
    ($this->receive)($transfer, 35, 3, 'Two bags lost')->assertOk()
        ->assertJsonPath('data.status', 'received')
        ->assertJsonPath('data.has_missing', true)
        ->assertJsonPath('data.lines.0.qty_missing', 2);

    $stock = stockOf($this->cement, $this->branch);
    expect((float) $stock->qty_on_hand)->toBe(35.0)
        ->and((float) $stock->qty_damaged)->toBe(3.0)
        ->and($stock->is_stocked)->toBeTrue()
        ->and(StockMovement::query()->where('reference_number', $transfer->number)->pluck('type')->all())->toBe(['transfer_out', 'transfer_in', 'transfer_in_damaged']);
});

it('receives a transfer once', function () {
    ($this->send)(40);
    $transfer = StockTransfer::query()->sole();
    ($this->receive)($transfer, 40)->assertOk();
    ($this->receive)($transfer, 40)->assertUnprocessable();

    expect((float) stockOf($this->cement, $this->branch)->qty_on_hand)->toBe(40.0);
});

it('refuses to send or receive too much', function () {
    ($this->send)(91)->assertUnprocessable()->assertJsonValidationErrors('lines.0.qty');
    expect(StockTransfer::query()->count())->toBe(0);

    ($this->send)(90)->assertCreated();
    ($this->receive)(StockTransfer::query()->sole(), 91)->assertUnprocessable()->assertJsonValidationErrors('lines.0.qty_good');
});

it('refuses parts of whole units, the same store and a closed one', function () {
    ($this->send)(1.5)->assertUnprocessable()->assertJsonValidationErrors('lines.0.qty');
    $lines = [['product_id' => $this->cement->id, 'qty' => 1]];
    $this->postJson('/api/v1/transfers', ['to_store_id' => $this->main->id, 'lines' => $lines])->assertUnprocessable()->assertJsonValidationErrors('to_store_id');
    $this->branch->update(['is_active' => false]);
    $this->postJson('/api/v1/transfers', ['to_store_id' => $this->branch->id, 'lines' => $lines])->assertUnprocessable()->assertJsonValidationErrors('to_store_id');
});

it('puts everything back when the sender cancels', function () {
    ($this->send)(40);
    $transfer = StockTransfer::query()->sole();

    $this->actingAs($this->receiver)->postJson("/api/v1/transfers/{$transfer->id}/cancel")->assertForbidden();
    $this->actingAs($this->sender)->postJson("/api/v1/transfers/{$transfer->id}/cancel")->assertOk()->assertJsonPath('data.status', 'cancelled');
    ($this->receive)($transfer, 40)->assertUnprocessable();

    expect((float) stockOf($this->cement)->qty_on_hand)->toBe(100.0)
        ->and((float) stockOf($this->cement, $this->branch)->qty_on_hand)->toBe(0.0);
});

it('lets only the receiving store count a transfer, and strangers see nothing', function () {
    ($this->send)(40);
    $transfer = StockTransfer::query()->sole();
    $count = ['lines' => [['line_id' => $transfer->lines()->value('id'), 'qty_good' => 40]]];
    $stranger = makeManager(makeStore('Cainta', 'CTA'));

    $this->actingAs($this->sender)->postJson("/api/v1/transfers/{$transfer->id}/receive", $count)->assertForbidden();
    $this->actingAs($stranger)->getJson("/api/v1/transfers/{$transfer->id}")->assertForbidden();
    $this->getJson('/api/v1/transfers')->assertOk()->assertJsonCount(0, 'data');
    $this->actingAs(User::factory()->clerk()->inStores($this->branch)->create())->getJson('/api/v1/transfers')->assertForbidden();
});

it('sorts transfers into incoming, sent and done', function () {
    ($this->send)(10);
    ($this->receive)(StockTransfer::query()->sole(), 10);
    ($this->send)(20);
    $count = fn (User $user, string $filter): int => count($this->actingAs($user)->getJson("/api/v1/transfers?filter={$filter}")->assertOk()->json('data'));

    expect($count($this->receiver, 'incoming'))->toBe(1)
        ->and($count($this->receiver, 'sent'))->toBe(0)
        ->and($count($this->sender, 'sent'))->toBe(1)
        ->and($count($this->sender, 'done'))->toBe(1);
});

it('finds transfers by number and by a product on them, misspelled too', function (string $search, int $found) {
    ($this->send)(10);

    $this->actingAs($this->sender)->getJson('/api/v1/transfers?filter=sent&search='.urlencode($search))->assertOk()->assertJsonCount($found, 'data');
})->with([['TRF-', 1], ['cement', 1], ['cemnt', 1], ['hammer', 0]]);
