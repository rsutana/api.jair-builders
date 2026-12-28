<?php

use App\Models\Brand;
use App\Models\Category;
use App\Models\PriceChange;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\Supplier;

beforeEach(function () {
    $this->category = Category::factory()->create(['name' => 'Cement & masonry', 'slug' => 'cement']);
});

it('lists products with stock status counts and value for the owner', function () {
    actingAsOwner();
    Product::factory()->for($this->category)->priced(285, 245)->withStock(120, reorder: 50)->create(['name' => 'Portland Cement']);
    Product::factory()->for($this->category)->priced(120, 95)->withStock(8, reorder: 20)->create(['name' => 'Coco Lumber']);
    Product::factory()->for($this->category)->priced(145, 118)->withStock(0, reorder: 30)->create(['name' => 'PVC Pipe']);
    Product::factory()->for($this->category)->priced(55)->withStock(0)->create(['name' => 'New screw']);

    $this->getJson('/api/v1/products?view=stock')->assertOk()->assertJsonPath('meta.stock_value', 120 * 245 + 8 * 95);
    $this->getJson('/api/v1/products')
        ->assertOk()
        ->assertJsonCount(4, 'data')
        ->assertJsonPath('meta.counts', ['all' => 4, 'low' => 1, 'out' => 1, 'nocost' => 1, 'damaged' => 0])
        ->assertJsonMissingPath('meta.stock_value')
        ->assertJsonPath('data.0.name', 'Coco Lumber')
        ->assertJsonPath('data.0.stock_status', 'low')
        ->assertJsonPath('data.0.margin_pct', 20.8);

    $this->getJson('/api/v1/products?filter=out')->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'PVC Pipe')->assertJsonPath('meta.total', 1);
    $this->getJson('/api/v1/products?filter=nocost')->assertJsonPath('data.0.stock_status', 'new');
});

it('counts held (reserved) quantity as unavailable', function () {
    actingAsOwner();
    Product::factory()->for($this->category)->withStock(25, reorder: 10, reserved: 20)->create();

    $this->getJson('/api/v1/products?filter=low')
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.qty_available', 5);
});

it('searches by name, sku and exact barcode', function (string $term) {
    actingAsOwner();
    Product::factory()->for($this->category)->create(['sku' => 'CEM-001', 'name' => 'Portland Cement 40kg', 'barcode' => '4800000001']);
    Product::factory()->for($this->category)->create(['sku' => 'NL-003', 'name' => 'Common Nail']);

    $this->getJson('/api/v1/products?search='.$term)->assertJsonCount(1, 'data')->assertJsonPath('data.0.sku', 'CEM-001');
})->with(['portland', 'cem-0', '4800000001']);

it('never sends cost, margin or value to a clerk', function () {
    actingAsClerk();
    $product = Product::factory()->for($this->category)->priced(285, 245)->create();

    foreach (['table', 'stock', 'option', 'pos'] as $view) {
        $this->getJson("/api/v1/products?view={$view}")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonMissingPath('data.0.average_cost')
            ->assertJsonMissingPath('data.0.margin_pct')
            ->assertJsonMissingPath('data.0.stock_value')
            ->assertJsonPath('meta.stock_value', null);
    }

    $this->getJson("/api/v1/products/{$product->id}")
        ->assertOk()
        ->assertJsonMissingPath('average_cost')
        ->assertJsonMissingPath('stock_value')
        ->assertJsonPath('has_cost', true);
});

it('hides inactive products from clerks', function () {
    actingAsClerk();
    Product::factory()->for($this->category)->create(['is_active' => false]);

    $this->getJson('/api/v1/products')->assertJsonCount(0, 'data');
});

it('creates a product with opening stock through the ledger', function () {
    actingAsOwner();

    $this->postJson('/api/v1/products', [
        'sku' => 'scr-010', 'name' => 'Wood Screw 3 in', 'category_id' => $this->category->id, 'unit' => 'box',
        'price' => 70, 'average_cost' => 52, 'stocks' => [['store_id' => mainStore()->id, 'reorder_level' => 10, 'opening_qty' => 40]],
    ])
        ->assertCreated()
        ->assertJsonPath('sku', 'SCR-010')
        ->assertJsonPath('min_price', 70)
        ->assertJsonPath('qty_on_hand', 40);

    $product = Product::query()->where('sku', 'SCR-010')->sole();
    expect(StockMovement::query()->where('product_id', $product->id)->sole()->qty_change)->toEqual('40.000')
        ->and(PriceChange::query()->where('product_id', $product->id)->count())->toBe(1);
});

it('rejects a duplicate sku and inconsistent prices', function () {
    actingAsOwner();
    Product::factory()->for($this->category)->create(['sku' => 'CEM-001']);

    $this->postJson('/api/v1/products', [
        'sku' => 'cem-001', 'name' => 'x', 'category_id' => $this->category->id, 'unit' => 'bag',
        'price' => 100, 'min_price' => 120, 'wholesale_price' => 150, 'wholesale_min_qty' => 10,
    ])->assertJsonValidationErrors(['sku', 'min_price', 'wholesale_price']);
});

it('forbids clerks from creating, editing or repricing products', function () {
    actingAsClerk();
    $product = Product::factory()->for($this->category)->create();

    $this->postJson('/api/v1/products', [])->assertForbidden();
    $this->patchJson("/api/v1/products/{$product->id}", ['name' => 'x'])->assertForbidden();
    $this->postJson("/api/v1/products/{$product->id}/price", ['price' => 1])->assertForbidden();
});

it('updates details and price together, logging the price change', function () {
    actingAsOwner(['name' => 'Ana Reyes']);
    $product = Product::factory()->for($this->category)->priced(285, 245, 265)->create();

    $this->patchJson("/api/v1/products/{$product->id}", ['name' => 'Cement 40kg', 'stocks' => [['store_id' => mainStore()->id, 'reorder_level' => 60]], 'price' => 290, 'min_price' => 270])
        ->assertOk()
        ->assertJsonPath('name', 'Cement 40kg')
        ->assertJsonPath('reorder_level', 60)
        ->assertJsonPath('price', 290)
        ->assertJsonPath('min_price', 270)
        ->assertJsonCount(1, 'price_history')
        ->assertJsonPath('price_history.0.old_price', 285)
        ->assertJsonPath('price_history.0.user.name', 'Ana Reyes')
        ->assertJsonPath('price_history.0.number', fn (string $number) => str_starts_with($number, 'PRC-'));
});

it('logs no price change when an update sends the same price', function () {
    actingAsOwner();
    $product = Product::factory()->for($this->category)->priced(285, 245, 265)->create();

    $this->patchJson("/api/v1/products/{$product->id}", ['name' => 'Cement 40kg', 'price' => 285, 'min_price' => 265])
        ->assertOk()
        ->assertJsonPath('name', 'Cement 40kg')
        ->assertJsonCount(0, 'price_history');
});

it('saves nothing when an update has a price below the minimum', function () {
    actingAsOwner();
    $product = Product::factory()->for($this->category)->priced(285, 245, 265)->create(['name' => 'Cement']);

    $this->patchJson("/api/v1/products/{$product->id}", ['name' => 'Cement 40kg', 'price' => 250])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['min_price']);

    expect($product->refresh())->name->toBe('Cement')->price->toEqual(285);
});

it('changes the price with a numbered history entry', function () {
    $owner = actingAsOwner(['name' => 'Ana Reyes']);
    $product = Product::factory()->for($this->category)->priced(285, 245, 265)->create();

    $this->postJson("/api/v1/products/{$product->id}/price", ['price' => 290])
        ->assertOk()
        ->assertJsonPath('data.price', 290)
        ->assertJsonPath('data.price_history.0.old_price', 285)
        ->assertJsonPath('data.price_history.0.user.name', 'Ana Reyes')
        ->assertJsonPath('number', fn (string $number) => str_starts_with($number, 'PRC-'));
});

it('refuses a price below the minimum unless the minimum comes down too', function () {
    actingAsOwner();
    $product = Product::factory()->for($this->category)->priced(285, 245, 265)->create();

    $this->postJson("/api/v1/products/{$product->id}/price", ['price' => 250])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['min_price']);

    $this->postJson("/api/v1/products/{$product->id}/price", ['price' => 250, 'min_price' => 240])
        ->assertOk()
        ->assertJsonPath('data.min_price', 240);
});

it('refuses a price change that changes nothing', function () {
    actingAsOwner();
    $product = Product::factory()->for($this->category)->priced(285, 245)->create();

    $this->postJson("/api/v1/products/{$product->id}/price", ['price' => 285])->assertUnprocessable();
});

it('lists categories and suppliers', function () {
    actingAsOwner();

    $this->getJson('/api/v1/categories')->assertOk()->assertJsonPath('0.slug', 'cement');
    $this->getJson('/api/v1/suppliers')->assertOk();
});

it('sets, changes and clears the brand of a product', function () {
    actingAsOwner();
    [$tibay, $agos] = Brand::factory()->count(2)->sequence(['name' => 'Tibay'], ['name' => 'Agos'])->create();

    $id = $this->postJson('/api/v1/products', [
        'sku' => 'CEM-009', 'name' => 'Cement 40kg', 'category_id' => $this->category->id, 'unit' => 'bag', 'price' => 285, 'brand_id' => $tibay->id,
    ])->assertCreated()->assertJsonPath('brand', ['id' => $tibay->id, 'name' => 'Tibay'])->json('id');

    $this->patchJson("/api/v1/products/{$id}", ['brand_id' => $agos->id])->assertOk()->assertJsonPath('brand.name', 'Agos');
    $this->patchJson("/api/v1/products/{$id}", ['brand_id' => null])->assertOk()->assertJsonPath('brand', null)->assertJsonPath('brand_id', null);
});

it('refuses an unknown brand and a blank name on update', function () {
    actingAsOwner();
    $product = Product::factory()->for($this->category)->create();

    $this->patchJson("/api/v1/products/{$product->id}", ['brand_id' => 999, 'name' => ''])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['brand_id', 'name' => 'required']);
});

it('keeps the price history in the answer to an update', function () {
    actingAsOwner();
    $product = Product::factory()->for($this->category)->priced(285, 245, 265)->create();
    $this->postJson("/api/v1/products/{$product->id}/price", ['price' => 290])->assertOk();

    $this->patchJson("/api/v1/products/{$product->id}", ['name' => 'Cement'])->assertOk()->assertJsonCount(1, 'price_history');
});

it('finds products by brand name and filters them by brand', function () {
    actingAsOwner();
    $tibay = Brand::factory()->create(['name' => 'Tibay']);
    Product::factory()->for($this->category)->for($tibay)->create(['sku' => 'CEM-001', 'name' => 'Portland Cement']);
    Product::factory()->for($this->category)->for(Brand::factory()->create(['name' => 'Agos']))->create(['sku' => 'PVC-012', 'name' => 'PVC Pipe']);
    Product::factory()->for($this->category)->create(['sku' => 'NL-003', 'name' => 'Common Nail']);

    foreach (['search=tiba', "brand_id={$tibay->id}"] as $query) {
        $this->getJson("/api/v1/products?{$query}")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.sku', 'CEM-001')
            ->assertJsonPath('data.0.brand.name', 'Tibay')
            ->assertJsonPath('meta.counts.all', 1);
    }
});

it('sorts the whole list by a column in both directions, ties by name', function (string $sort, array $ascending, array $descending) {
    actingAsOwner();
    Product::factory()->for($this->category)->priced(300, 200)->withStock(5, reorder: 30, damaged: 1)->create(['name' => 'Cement']);
    Product::factory()->for($this->category)->priced(20, 10)->withStock(40, reorder: 20, damaged: 0)->create(['name' => 'Bolt']);
    Product::factory()->for($this->category)->priced(900, 800)->withStock(-3, reorder: 10, damaged: 2)->create(['name' => 'Drill']);
    Product::factory()->for($this->category)->priced(50)->withStock(40, reorder: 20, damaged: 0)->create(['name' => 'Anchor']);

    $names = fn (string $direction): array => $this->getJson("/api/v1/products?sort={$sort}&direction={$direction}")->assertOk()->json('data.*.name');

    expect($names('asc'))->toBe($ascending)->and($names('desc'))->toBe($descending);
})->with([
    'name' => ['name', ['Anchor', 'Bolt', 'Cement', 'Drill'], ['Drill', 'Cement', 'Bolt', 'Anchor']],
    'on hand' => ['qty_on_hand', ['Drill', 'Cement', 'Anchor', 'Bolt'], ['Anchor', 'Bolt', 'Cement', 'Drill']],
    'reorder level' => ['reorder_level', ['Drill', 'Anchor', 'Bolt', 'Cement'], ['Cement', 'Anchor', 'Bolt', 'Drill']],
    'damaged' => ['qty_damaged', ['Anchor', 'Bolt', 'Cement', 'Drill'], ['Drill', 'Cement', 'Anchor', 'Bolt']],
    'value, negative stock and no cost as zero' => ['stock_value', ['Anchor', 'Drill', 'Bolt', 'Cement'], ['Cement', 'Bolt', 'Anchor', 'Drill']],
]);

it('refuses an unknown sort column or direction', function () {
    actingAsOwner();

    $this->getJson('/api/v1/products?sort=average_cost')->assertJsonValidationErrorFor('sort');
    $this->getJson('/api/v1/products?sort=name&direction=up')->assertJsonValidationErrorFor('direction');
});

it('does not let a clerk sort by value, which would reveal costs', function () {
    actingAsClerk();

    $this->getJson('/api/v1/products?sort=stock_value')->assertUnprocessable()->assertJsonValidationErrorFor('sort');
    $this->getJson('/api/v1/products?sort=qty_on_hand')->assertOk();
});

it('filters products and their counts by preferred supplier', function () {
    actingAsOwner();
    $supplier = Supplier::factory()->create();
    Product::factory()->for($this->category)->withStock(2)->create(['name' => 'Cement', 'preferred_supplier_id' => $supplier->id]);
    Product::factory()->for($this->category)->withStock(2)->create(['name' => 'Bolt', 'preferred_supplier_id' => Supplier::factory()->create()->id]);
    Product::factory()->for($this->category)->withStock(2)->create(['name' => 'Drill']);

    $this->getJson("/api/v1/products?supplier_id={$supplier->id}")
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.name', 'Cement')
        ->assertJsonPath('meta.counts.all', 1)
        ->assertJsonPath('meta.counts.low', 1);

    $this->getJson('/api/v1/products?supplier_id=999')->assertJsonValidationErrorFor('supplier_id');
});
