<?php

use App\Models\Customer;
use App\Models\PriceChange;
use App\Models\Product;
use App\Models\Supplier;

beforeEach(function () {
    seedStore();
    $this->main = mainStore();
    $this->branch = makeStore();
    $this->owner = actingAsOwner();
    $this->cement = Product::factory()->priced(285, 200, 265)->withStock(100)->withStock(50, store: $this->branch)->create();
    $this->setBranchPrice = fn (?array $prices) => $this->patchJson("/api/v1/products/{$this->cement->id}", ['stocks' => [['store_id' => $this->branch->id, 'prices' => $prices]]]);
});

it('sells at the price of the store and at the normal one elsewhere', function () {
    ($this->setBranchPrice)(['price' => 300, 'min_price' => 280])->assertOk()->assertJsonPath('price', 285)->assertJsonPath('has_store_prices', true);

    $quote = fn (int $storeId) => $this->postJson('/api/v1/pos/quote', ['store_id' => $storeId, 'customer_id' => Customer::walkIn()->id, 'lines' => [cartLine($this->cement, 1)]])->assertOk();
    $quote($this->branch->id)->assertJsonPath('lines.0.unit_price', 300);
    $quote($this->main->id)->assertJsonPath('lines.0.unit_price', 285);

    $this->getJson("/api/v1/products?store_id={$this->branch->id}")->assertJsonPath('data.0.price', 285)->assertJsonPath('data.0.selling.price', 300)->assertJsonPath('data.0.selling.is_store_price', true);
    expect(PriceChange::query()->sole())->store_id->toBe($this->branch->id)->new_price->toEqual('300.00');
});

it('keeps the store price when the normal price changes, until the store goes back to it', function () {
    ($this->setBranchPrice)(['price' => 300]);
    $this->patchJson("/api/v1/products/{$this->cement->id}", ['price' => 290, 'min_price' => 270])->assertOk();
    $selling = fn (): mixed => $this->getJson("/api/v1/products/{$this->cement->id}?store_id={$this->branch->id}")->assertOk()->json('selling.price');

    expect($selling())->toEqual(300);
    ($this->setBranchPrice)(null)->assertOk();
    expect($selling())->toEqual(290);
});

it('refuses a store minimum above its price', function () {
    ($this->setBranchPrice)(['price' => 300, 'min_price' => 310])->assertUnprocessable();
});

it('averages cost over every store and what is on its way between them', function () {
    $this->postJson('/api/v1/transfers', ['store_id' => $this->main->id, 'to_store_id' => $this->branch->id, 'lines' => [['product_id' => $this->cement->id, 'qty' => 30]]])->assertCreated();

    $this->postJson('/api/v1/goods-receipts', [
        'store_id' => $this->branch->id, 'supplier_id' => Supplier::factory()->create()->id, 'delivery_receipt_no' => 'DR-1', 'freight' => 0,
        'lines' => [['product_id' => $this->cement->id, 'qty_good' => 50, 'qty_damaged' => 0, 'unit_cost' => 240]],
    ])->assertCreated();

    // 150 bags at 200 (70 + 50 in stores, 30 on the truck) and 50 at 240.
    expect((float) $this->cement->fresh()->average_cost)->toBe(210.0)
        ->and((float) stockOf($this->cement, $this->branch)->qty_on_hand)->toBe(100.0);
});
