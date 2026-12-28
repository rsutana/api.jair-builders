<?php

use App\Models\Brand;
use App\Models\Customer;
use App\Models\HeldSale;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\Sale;
use App\Models\StockTransfer;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * A list sends what its table shows and nothing else; the rest comes with the record a click opens.
 */
beforeEach(function () {
    seedStore();
    $this->main = mainStore();
    $this->branch = makeStore();
    $this->owner = actingAsOwner(['name' => 'Ana Reyes']);
    $this->make = function (): void {
        $product = Product::factory()->for(Brand::factory())->priced(285, 245)->withStock(100, reorder: 200, max: 300)->withStock(10, damaged: 1, store: $this->branch)->create();
        $cart = ['store_id' => $this->main->id, 'customer_id' => Customer::walkIn()->id, 'lines' => [cartLine($product, 1)]];
        $line = ['product_id' => $product->id];
        sellIn($this->main, $this->owner, $product, 1);
        $this->postJson('/api/v1/held-sales', $cart)->assertCreated();
        $this->postJson('/api/v1/transfers', ['store_id' => $this->main->id, 'to_store_id' => $this->branch->id, 'lines' => [[...$line, 'qty' => 2]]])->assertCreated();
        $this->postJson('/api/v1/purchase-orders', ['store_id' => $this->main->id, 'supplier_id' => Supplier::factory()->create()->id, 'status' => 'ordered', 'lines' => [[...$line, 'qty_ordered' => 3, 'unit_cost' => 245]]])->assertCreated();
        User::factory()->clerk()->inStores($this->main)->create(['notes' => 'On probation', 'emergency_contact_name' => 'Tess']);
    };
});

it('sends only what the list shows', function (string $path, array $fields) {
    ($this->make)();

    $row = $this->getJson("/api/v1/{$path}")->assertOk()->json(str_contains($path, 'held') || str_contains($path, 'users') || str_contains($path, 'suppliers') ? '0' : 'data.0');
    expect(array_keys($row))->toEqualCanonicalizing($fields);
})->with([
    'products' => ['products', ['id', 'sku', 'name', 'category', 'brand', 'unit', 'qty_available', 'selling', 'has_store_prices', 'stock_status', 'average_cost', 'margin_pct']],
    'stock' => ['products?view=stock', ['id', 'sku', 'name', 'unit', 'qty_on_hand', 'qty_reserved', 'qty_available', 'qty_damaged', 'reorder_level', 'stock_status', 'stores', 'average_cost', 'stock_value']],
    'products to pick' => ['products?view=option', ['id', 'sku', 'name', 'barcode', 'category', 'brand', 'unit', 'is_decimal_qty', 'is_active', 'selling', 'qty_available', 'reorder_level', 'stock_status', 'average_cost']],
    'counter' => ['products?view=pos', ['id', 'sku', 'name', 'barcode', 'category_id', 'category', 'brand', 'unit', 'is_decimal_qty', 'selling', 'qty_available', 'reorder_level', 'stock_status', 'stores']],
    'sales' => ['sales', ['id', 'number', 'display_status', 'store', 'customer', 'cashier', 'payment_method_label', 'total', 'created_at']],
    'held sales' => ['held-sales', ['id', 'number', 'customer', 'user', 'line_count', 'estimated_total', 'created_at']],
    'transfers' => ['transfers?filter=sent', ['id', 'number', 'status', 'status_label', 'from_store', 'to_store', 'sent_by', 'line_count', 'has_missing', 'created_at']],
    'purchase orders' => ['purchase-orders', ['id', 'number', 'status', 'status_label', 'store', 'supplier', 'ordered_at', 'due_date', 'total', 'line_count', 'received_pct']],
    'customers' => ['customers', ['id', 'name', 'type_label', 'phone', 'terms_label', 'is_system', 'has_credit', 'available_credit', 'status', 'balance']],
    'users' => ['users', ['id', 'name', 'initials', 'username', 'email', 'mobile', 'role', 'role_label', 'is_active', 'signs_in_with_pin', 'has_app_login', 'last_login_at', 'store_ids']],
    'suppliers' => ['suppliers', ['id', 'name']],
]);

it('refuses a view that does not exist', function () {
    $this->getJson('/api/v1/products?view=everything')->assertJsonValidationErrorFor('view');
});

it('leaves the counts out for the search preview and the counter', function (string $view) {
    $this->getJson("/api/v1/products?view={$view}")->assertOk()->assertJsonMissingPath('meta.counts')->assertJsonPath('meta.total', 0);
})->with(['option', 'pos']);

it('asks the database as often for many rows as for one', function (string $path) {
    $queries = function () use ($path): int {
        app()->forgetScopedInstances();
        DB::flushQueryLog();
        $this->getJson("/api/v1/{$path}")->assertOk();

        return count(DB::getQueryLog());
    };
    DB::enableQueryLog();
    ($this->make)();
    $queries();
    $one = $queries();
    foreach (range(1, 4) as $_) {
        ($this->make)();
    }

    expect($queries())->toBe($one);
})->with(['products', 'products?view=stock', 'products?view=option', 'products?view=pos', 'sales', 'held-sales', 'transfers?filter=sent', 'purchase-orders', 'customers', 'users', 'stock/movements']);

it('says the same in the list as in the opened record', function () {
    $product = Product::factory()->priced(285, 245)->withStock(100)->create();
    sellIn($this->main, $this->owner, $product, 2);
    $line = Sale::query()->sole()->lines()->sole();
    $this->postJson('/api/v1/sales/'.Sale::query()->value('id').'/returns', ['reason' => 'Changed mind', 'refund_method' => 'cash', 'lines' => [['sale_line_id' => $line->id, 'qty_good' => 1, 'qty_damaged' => 0]]])->assertSuccessful();

    $this->postJson('/api/v1/transfers', ['store_id' => $this->main->id, 'to_store_id' => $this->branch->id, 'lines' => [['product_id' => $product->id, 'qty' => 10]]])->assertCreated();
    $transfer = StockTransfer::query()->sole();
    $this->postJson("/api/v1/transfers/{$transfer->id}/receive", ['note' => 'One lost', 'lines' => [['line_id' => $transfer->lines()->value('id'), 'qty_good' => 8, 'qty_damaged' => 1]]])->assertOk();

    $this->postJson('/api/v1/purchase-orders', ['store_id' => $this->main->id, 'supplier_id' => Supplier::factory()->create()->id, 'status' => 'ordered', 'lines' => [['product_id' => $product->id, 'qty_ordered' => 10, 'unit_cost' => 245]]])->assertCreated();
    $order = PurchaseOrder::query()->sole();
    $this->postJson("/api/v1/purchase-orders/{$order->id}/receipts", ['delivery_receipt_no' => 'DR-1', 'freight' => 0, 'lines' => [['purchase_order_line_id' => $order->lines()->value('id'), 'qty_good' => 3, 'qty_damaged' => 1]]])->assertSuccessful();

    foreach ([
        ['sales', 'sales/'.Sale::query()->value('id'), ['display_status' => 'partly_returned']],
        ['transfers?filter=done', "transfers/{$transfer->id}", ['line_count' => 1, 'has_missing' => true]],
        ['purchase-orders', "purchase-orders/{$order->id}", ['line_count' => 1, 'received_pct' => 40]],
        ['products', "products/{$product->id}", ['stock_status' => 'in_stock', 'margin_pct' => 14]],
    ] as [$list, $detail, $figures]) {
        foreach ($figures as $field => $value) {
            expect($this->getJson("/api/v1/{$list}")->assertOk()->json("data.0.{$field}"))->toEqual($value)
                ->and($this->getJson("/api/v1/{$detail}")->assertOk()->json($field))->toEqual($value);
        }
    }
});

it('resumes a held sale with all the counter needs for its cart', function () {
    ($this->make)();

    $this->postJson('/api/v1/held-sales/'.HeldSale::query()->value('id').'/resume')
        ->assertOk()
        ->assertJsonPath('lines.0.product.selling.price', 285)
        ->assertJsonPath('lines.0.product.stores.1.qty_available', 10)
        ->assertJsonMissingPath('lines.0.product.average_cost');
});

it('sends the notes and emergency contact of a user only when they are opened', function () {
    ($this->make)();
    $user = User::query()->where('notes', 'On probation')->sole();

    $this->getJson('/api/v1/users')->assertOk()->assertDontSee('On probation');
    $this->getJson("/api/v1/users/{$user->id}")->assertOk()
        ->assertJsonPath('notes', 'On probation')
        ->assertJsonPath('emergency_contact_name', 'Tess')
        ->assertJsonPath('store_ids', [$this->main->id])
        ->assertJsonMissingPath('permissions');
});
