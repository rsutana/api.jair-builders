<?php

use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Services\ReceivingService;

beforeEach(function () {
    $this->owner = actingAsOwner();
    $this->supplier = Supplier::factory()->create(['name' => 'Northline Building Supplies']);
    $this->cement = Product::factory()->priced(285, 245)->withStock(120)->create(['name' => 'Portland Cement', 'reorder_level' => 50, 'max_stock' => 300, 'preferred_supplier_id' => $this->supplier->id]);
    $this->paint = Product::factory()->priced(620, 520)->withStock(18)->create(['name' => 'Latex Paint', 'reorder_level' => 20, 'max_stock' => 60, 'preferred_supplier_id' => $this->supplier->id]);
    $this->screw = Product::factory()->priced(55, 41)->withStock(40)->create(['name' => 'Wood Screw']);
});

function orderPo(array $overrides = []): PurchaseOrder
{
    $id = test()->postJson('/api/v1/purchase-orders', [
        'supplier_id' => test()->supplier->id, 'status' => 'ordered', 'due_date' => today()->toDateString(),
        'lines' => [
            ['product_id' => test()->cement->id, 'qty_ordered' => 100, 'unit_cost' => 245],
            ['product_id' => test()->paint->id, 'qty_ordered' => 24, 'unit_cost' => 520],
            ['product_id' => test()->screw->id, 'qty_ordered' => 60, 'unit_cost' => 41],
        ],
        ...$overrides,
    ])->assertCreated()->json('id');

    return PurchaseOrder::query()->with('lines')->findOrFail($id);
}

function lineFor(PurchaseOrder $po, Product $product): int
{
    return $po->lines->firstWhere('product_id', $product->id)->id;
}

it('creates a numbered purchase order without touching stock', function () {
    $po = orderPo();

    expect($po->number)->toBe('PO-'.now()->year.'-00001')
        ->and((float) $po->total)->toBe(24500 + 12480 + 2460.0)
        ->and((float) $this->cement->fresh()->qty_on_hand)->toBe(120.0)
        ->and(StockMovement::query()->count())->toBe(0);
});

it('lists purchase orders with more than one line', function () {
    $po = orderPo();

    $this->getJson('/api/v1/purchase-orders')
        ->assertOk()
        ->assertJsonPath('data.0.number', $po->number)
        ->assertJsonPath('data.0.line_count', 3);
});

it('previews the new moving average cost with freight spread by value', function () {
    $po = orderPo();

    $this->postJson("/api/v1/purchase-orders/{$po->id}/receipts", [
        'preview' => true, 'freight' => 800,
        'lines' => [
            ['purchase_order_line_id' => lineFor($po, $this->cement), 'qty_good' => 100],
            ['purchase_order_line_id' => lineFor($po, $this->paint), 'qty_good' => 24],
            ['purchase_order_line_id' => lineFor($po, $this->screw), 'qty_good' => 60],
        ],
    ])
        ->assertOk()
        ->assertJsonPath('lines.0.freight_share', 496.96)
        ->assertJsonPath('lines.0.avg_cost_after', 247.2589)
        ->assertJsonPath('lines.0.qty_on_hand_after', 220)
        ->assertJsonPath('total_value', 40240);

    expect(StockMovement::query()->count())->toBe(0);
});

it('posts a partial receipt with damaged units and marks the PO partially received', function () {
    $po = orderPo();

    $this->postJson("/api/v1/purchase-orders/{$po->id}/receipts", [
        'delivery_receipt_no' => 'DR-88120', 'freight' => 0,
        'lines' => [
            ['purchase_order_line_id' => lineFor($po, $this->cement), 'qty_good' => 98, 'qty_damaged' => 2],
            ['purchase_order_line_id' => lineFor($po, $this->paint), 'qty_good' => 12],
        ],
    ])
        ->assertCreated()
        ->assertJsonPath('number', 'GR-'.now()->year.'-00001')
        ->assertJsonPath('data.damaged_value', 490);

    $cement = $this->cement->fresh();
    expect((float) $cement->qty_on_hand)->toBe(218.0)
        ->and((float) $cement->qty_damaged)->toBe(2.0)
        ->and($po->fresh()->status)->toBe('partially_received');

    $this->getJson("/api/v1/purchase-orders/{$po->id}")
        ->assertJsonPath('lines.0.qty_outstanding', 0)
        ->assertJsonPath('lines.1.qty_outstanding', 12)
        ->assertJsonPath('receipts.0.delivery_receipt_no', 'DR-88120');
});

it('marks the PO received when nothing is outstanding and refuses more', function () {
    $po = orderPo(['lines' => [['product_id' => $this->screw->id, 'qty_ordered' => 60, 'unit_cost' => 41]]]);
    $line = ['purchase_order_line_id' => lineFor($po, $this->screw), 'qty_good' => 60];

    $this->postJson("/api/v1/purchase-orders/{$po->id}/receipts", ['delivery_receipt_no' => 'DR-1', 'lines' => [$line]])->assertCreated();
    expect($po->fresh()->status)->toBe('received');

    $this->postJson("/api/v1/purchase-orders/{$po->id}/receipts", ['delivery_receipt_no' => 'DR-2', 'lines' => [$line]])->assertUnprocessable();
});

it('requires the delivery receipt number and a count', function () {
    $po = orderPo();

    $this->postJson("/api/v1/purchase-orders/{$po->id}/receipts", ['lines' => [['purchase_order_line_id' => lineFor($po, $this->cement), 'qty_good' => 1]]])
        ->assertJsonValidationErrors(['delivery_receipt_no']);

    $this->postJson("/api/v1/purchase-orders/{$po->id}/receipts", ['delivery_receipt_no' => 'DR-1', 'lines' => [['purchase_order_line_id' => lineFor($po, $this->cement), 'qty_good' => 0]]])
        ->assertUnprocessable();

    $this->postJson("/api/v1/purchase-orders/{$po->id}/receipts", ['delivery_receipt_no' => 'DR-1', 'lines' => [['purchase_order_line_id' => lineFor($po, $this->cement), 'qty_good' => 101]]])
        ->assertUnprocessable();
});

it('cannot receive a draft PO; a draft becomes ordered then can be cancelled', function () {
    $po = orderPo(['status' => 'draft']);

    $this->postJson("/api/v1/purchase-orders/{$po->id}/receipts", ['delivery_receipt_no' => 'DR-1', 'lines' => [['purchase_order_line_id' => lineFor($po, $this->cement), 'qty_good' => 1]]])
        ->assertUnprocessable();

    $this->patchJson("/api/v1/purchase-orders/{$po->id}", ['status' => 'ordered'])->assertOk()->assertJsonPath('status', 'ordered');
    $this->patchJson("/api/v1/purchase-orders/{$po->id}", ['lines' => [['product_id' => $this->cement->id, 'qty_ordered' => 1, 'unit_cost' => 1]]])->assertUnprocessable();
    $this->patchJson("/api/v1/purchase-orders/{$po->id}", ['status' => 'cancelled'])->assertOk();
    $this->patchJson("/api/v1/purchase-orders/{$po->id}", ['status' => 'ordered'])->assertUnprocessable();
});

it('posts a direct receipt and sets the first cost of a new product', function () {
    $new = Product::factory()->priced(70)->withStock(0)->create();

    $this->postJson('/api/v1/goods-receipts', [
        'supplier_id' => $this->supplier->id, 'delivery_receipt_no' => 'DR-9', 'freight' => 100,
        'lines' => [['product_id' => $new->id, 'qty_good' => 50, 'unit_cost' => 52]],
    ])->assertCreated();

    expect((float) $new->fresh()->average_cost)->toBe(54.0)
        ->and((float) $new->fresh()->qty_on_hand)->toBe(50.0);
});

it('suggests what to reorder, net of what is already on order', function () {
    orderPo(['lines' => [['product_id' => $this->paint->id, 'qty_ordered' => 24, 'unit_cost' => 520]]]);

    $this->getJson('/api/v1/purchase-orders/suggestions')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.product.name', 'Latex Paint')
        ->assertJsonPath('data.0.on_order', 24)
        ->assertJsonPath('data.0.suggested', 18);
});

it('is owner-only', function () {
    actingAsClerk();

    $this->getJson('/api/v1/purchase-orders')->assertForbidden();
    $this->postJson('/api/v1/goods-receipts', [])->assertForbidden();
});

it('accepts whole quantities passed as integers by internal callers', function () {
    $po = orderPo(['lines' => [['product_id' => $this->screw->id, 'qty_ordered' => 60, 'unit_cost' => 41]]]);

    $receipt = app(ReceivingService::class)->post(
        $this->owner, $po, $this->supplier,
        [['product_id' => $this->screw->id, 'purchase_order_line_id' => lineFor($po, $this->screw), 'qty_good' => 60, 'qty_damaged' => 0, 'unit_cost' => 41]],
        0, 'DR-1', null,
    );

    expect($receipt->number)->toStartWith('GR-');
});
