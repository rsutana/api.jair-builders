<?php

use App\Models\Product;
use App\Models\StockMovement;

beforeEach(function () {
    actingAsOwner();
    $this->paint = Product::factory()->priced(620, 520)->withStock(18)->create(['qty_damaged' => 2]);
});

it('restores damaged units to sellable stock with two ledger rows', function () {
    $this->postJson("/api/v1/stock/damaged/{$this->paint->id}/restore")
        ->assertOk()
        ->assertJsonPath('data.qty_on_hand', 20)
        ->assertJsonPath('data.qty_damaged', 0)
        ->assertJsonPath('number', fn (string $n) => str_starts_with($n, 'ADJ-'));

    expect(StockMovement::query()->count())->toBe(2);
});

it('writes off part of the damaged units', function () {
    $this->postJson("/api/v1/stock/damaged/{$this->paint->id}/write-off", ['qty' => 1])
        ->assertOk()
        ->assertJsonPath('data.qty_damaged', 1)
        ->assertJsonPath('data.qty_on_hand', 18);
});

it('refuses to move more than is in damaged', function () {
    $this->postJson("/api/v1/stock/damaged/{$this->paint->id}/write-off", ['qty' => 3])->assertUnprocessable();

    $clean = Product::factory()->create();
    $this->postJson("/api/v1/stock/damaged/{$clean->id}/restore")->assertUnprocessable();
});

it('lists products with damaged units through the product filter', function () {
    Product::factory()->create();

    $this->getJson('/api/v1/products?filter=damaged')
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.damaged_value', 1040);
});
