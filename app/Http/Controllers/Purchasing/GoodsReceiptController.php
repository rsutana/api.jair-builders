<?php

namespace App\Http\Controllers\Purchasing;

use App\Http\Controllers\Controller;
use App\Http\Requests\Purchasing\ReceiveGoodsRequest;
use App\Http\Resources\GoodsReceiptResource;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Services\CurrentStore;
use App\Services\ReceivingService;
use Illuminate\Http\JsonResponse;

class GoodsReceiptController extends Controller
{
    public function __construct(private ReceivingService $receiving, private CurrentStore $store) {}

    /**
     * POST /purchase-orders/{id}/receipts — receive against a PO, in the store that ordered.
     */
    public function storeForOrder(ReceiveGoodsRequest $request, PurchaseOrder $purchaseOrder): JsonResponse
    {
        return $this->receive($request, $purchaseOrder, $purchaseOrder->supplier()->firstOrFail());
    }

    /**
     * POST /goods-receipts — direct receipt without a purchase order.
     */
    public function storeDirect(ReceiveGoodsRequest $request): JsonResponse
    {
        return $this->receive($request, null, Supplier::query()->findOrFail((int) $request->validated('supplier_id')));
    }

    private function receive(ReceiveGoodsRequest $request, ?PurchaseOrder $order, Supplier $supplier): JsonResponse
    {
        $store = $order === null ? $this->store->require() : $order->store()->firstOrFail();
        $lines = $request->receiptLines($order);
        $freight = (float) ($request->validated('freight') ?? 0);

        if ($request->boolean('preview')) {
            $preview = $this->receiving->preview($store, $order, $lines, $freight);

            return response()->json([
                'freight' => $preview['freight'],
                'total_value' => $preview['total_value'],
                'damaged_value' => $preview['damaged_value'],
                'lines' => array_map(fn (array $line): array => [
                    'product_id' => $line['product']->id,
                    'name' => $line['product']->name,
                    'unit' => $line['product']->unit,
                    'purchase_order_line_id' => $line['purchase_order_line_id'],
                    'qty_good' => $line['qty_good'],
                    'qty_damaged' => $line['qty_damaged'],
                    'unit_cost' => $line['unit_cost'],
                    'freight_share' => $line['freight_share'],
                    'qty_on_hand_before' => $line['qty_on_hand_before'],
                    'qty_on_hand_after' => $line['qty_on_hand_after'],
                    'company_qty_before' => $line['company_qty_before'],
                    'avg_cost_before' => $line['avg_cost_before'],
                    'avg_cost_after' => $line['avg_cost_after'],
                    'outstanding_after' => $line['outstanding_after'],
                ], $preview['lines']),
            ]);
        }

        $receipt = $this->receiving->post(
            $request->user(), $store, $order, $supplier, $lines, $freight,
            (string) $request->validated('delivery_receipt_no'), $request->validated('supplier_invoice_no'),
        );

        return (new GoodsReceiptResource($receipt->load(['supplier', 'store', 'purchaseOrder', 'receiver', 'lines.product'])))
            ->additional(['number' => $receipt->number])
            ->response()
            ->setStatusCode(201);
    }
}
