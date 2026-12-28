<?php

use App\Models\Product;
use App\Models\StockAdjustment;
use App\Models\StockMovement;

beforeEach(function () {
    $this->owner = actingAsOwner(['name' => 'Ana Reyes']);
    $this->product = Product::factory()->priced(28, 22)->withStock(450)->create(['name' => 'THHN Wire', 'is_decimal_qty' => true]);
});

it('posts a counted quantity as the difference', function () {
    $this->postJson('/api/v1/stock/adjustments', [
        'product_id' => $this->product->id, 'mode' => 'count', 'qty' => 445.5, 'reason' => 'count_correction', 'note' => 'Shelf B',
    ])
        ->assertCreated()
        ->assertJsonPath('qty_before', 450)
        ->assertJsonPath('qty_change', -4.5)
        ->assertJsonPath('qty_after', 445.5)
        ->assertJsonPath('number', 'ADJ-MAIN-'.now()->year.'-00001');

    $movement = StockMovement::query()->sole();
    expect((float) stockOf($this->product)->qty_on_hand)->toBe(445.5)
        ->and($movement->reference_number)->toBe('ADJ-MAIN-'.now()->year.'-00001')
        ->and($movement->note)->toBe('Count correction · Shelf B')
        ->and($movement->user_id)->toBe($this->owner->id);
});

it('posts a signed change in delta mode', function () {
    $this->postJson('/api/v1/stock/adjustments', [
        'product_id' => $this->product->id, 'mode' => 'delta', 'qty' => 5, 'reason' => 'found_stock',
    ])->assertCreated()->assertJsonPath('qty_after', 455);
});

it('refuses to go below zero, to post no change, or to skip the reason', function (array $payload, string $field) {
    $this->postJson('/api/v1/stock/adjustments', ['product_id' => $this->product->id, ...$payload])
        ->assertUnprocessable()
        ->assertJsonValidationErrors([$field]);

    expect(StockAdjustment::query()->count())->toBe(0);
})->with([
    'below zero' => [['mode' => 'delta', 'qty' => -451, 'reason' => 'theft_or_loss'], 'qty'],
    'no change' => [['mode' => 'count', 'qty' => 450, 'reason' => 'count_correction'], 'qty'],
    'negative count' => [['mode' => 'count', 'qty' => -1, 'reason' => 'count_correction'], 'qty'],
    'no reason' => [['mode' => 'delta', 'qty' => 1], 'reason'],
    'unknown reason' => [['mode' => 'delta', 'qty' => 1, 'reason' => 'gift'], 'reason'],
]);

it('only takes whole numbers for products sold in whole units', function () {
    $hammer = Product::factory()->withStock(9)->create();

    $this->postJson('/api/v1/stock/adjustments', ['product_id' => $hammer->id, 'mode' => 'delta', 'qty' => 0.5, 'reason' => 'found_stock'])
        ->assertJsonValidationErrors(['qty']);
});

it('is owner-only', function () {
    actingAsClerk();

    $this->postJson('/api/v1/stock/adjustments', ['product_id' => $this->product->id, 'mode' => 'delta', 'qty' => 1, 'reason' => 'found_stock'])->assertForbidden();
    $this->getJson('/api/v1/stock/movements')->assertForbidden();
});

it('lists the movement ledger newest first with filters', function () {
    $other = Product::factory()->withStock(10)->create();
    $this->postJson('/api/v1/stock/adjustments', ['product_id' => $this->product->id, 'mode' => 'delta', 'qty' => 5, 'reason' => 'found_stock']);
    $this->postJson('/api/v1/stock/adjustments', ['product_id' => $other->id, 'mode' => 'delta', 'qty' => -1, 'reason' => 'damaged']);

    $this->getJson('/api/v1/stock/movements')
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.product.name', $other->name)
        ->assertJsonPath('data.0.type_label', 'Adjustment')
        ->assertJsonPath('data.0.user.name', 'Ana Reyes');

    $this->getJson("/api/v1/stock/movements?product_id={$this->product->id}")->assertJsonCount(1, 'data');
    $this->getJson('/api/v1/stock/movements?search=THHN')->assertJsonCount(1, 'data');
    $this->getJson('/api/v1/stock/movements?search=wire+thhn')->assertJsonCount(1, 'data');
});
