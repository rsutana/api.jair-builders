<?php

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use App\Models\GoodsReceipt;
use App\Models\Lookups\DocumentType;
use App\Models\Lookups\PurchaseOrderStatus;
use App\Models\Lookups\StockBucket;
use App\Models\Lookups\StockMovementType;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderLine;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Goods receipts: count what arrived, preview the new moving average cost, then post (GR-…).
 * Ordering never changes stock; only a posted receipt does.
 */
class ReceivingService
{
    public function __construct(
        private DocumentNumberService $numbers,
        private StockService $stock,
    ) {}

    /**
     * @param  list<array{product_id: int, purchase_order_line_id: int|null, qty_good: float, qty_damaged: float, unit_cost: float}>  $lines
     * @return array{lines: list<array{product: Product, purchase_order_line_id: int|null, qty_good: float, qty_damaged: float, unit_cost: float, freight_share: float, qty_on_hand_before: float, qty_on_hand_after: float, avg_cost_before: float|null, avg_cost_after: float, outstanding_after: float|null}>, freight: float, total_value: float, damaged_value: float}
     */
    public function preview(?PurchaseOrder $order, array $lines, float $freight): array
    {
        $lines = array_values(array_filter(array_map(fn (array $line): array => [
            ...$line,
            'qty_good' => round((float) $line['qty_good'], 3),
            'qty_damaged' => round((float) $line['qty_damaged'], 3),
            'unit_cost' => (float) $line['unit_cost'],
        ], $lines), fn (array $line): bool => $line['qty_good'] > 0 || $line['qty_damaged'] > 0));

        if ($lines === []) {
            throw new BusinessRuleException('Count at least one line.', ['lines' => ['Nothing was counted.']]);
        }

        $orderLines = $order?->lines()->get()->keyBy('id');
        $products = Product::query()->whereIn('id', array_column($lines, 'product_id'))->get()->keyBy('id');
        $acceptedValue = array_sum(array_map(fn (array $line): float => $line['qty_good'] * $line['unit_cost'], $lines));
        $result = [];

        foreach ($lines as $index => $line) {
            $product = $products->get($line['product_id']) ?? throw new BusinessRuleException('Unknown product.');
            $orderLine = $line['purchase_order_line_id'] !== null ? $orderLines?->get($line['purchase_order_line_id']) : null;

            if ($order !== null && ! $orderLine instanceof PurchaseOrderLine) {
                throw new BusinessRuleException('That line is not on this purchase order.', ["lines.{$index}.purchase_order_line_id" => ['Not on this PO.']]);
            }

            if ($orderLine instanceof PurchaseOrderLine && $orderLine->outstandingQty() + 0.0005 < $line['qty_good'] + $line['qty_damaged']) {
                throw new BusinessRuleException(
                    "Only {$orderLine->outstandingQty()} {$product->unit} of {$product->name} are still on order.",
                    ["lines.{$index}.qty_good" => ['More than is on order.']],
                );
            }

            if (! $product->is_decimal_qty && (floor($line['qty_good']) !== $line['qty_good'] || floor($line['qty_damaged']) !== $line['qty_damaged'])) {
                throw new BusinessRuleException("{$product->name} is counted in whole units.", ["lines.{$index}.qty_good" => ['Whole numbers only.']]);
            }

            $share = $acceptedValue > 0 ? round($freight * ($line['qty_good'] * $line['unit_cost']) / $acceptedValue, 2) : 0.0;
            $onHand = (float) $product->qty_on_hand;
            $avg = $product->average_cost !== null ? (float) $product->average_cost : null;
            $weight = max(0.0, $onHand);
            $newAvg = $line['qty_good'] > 0
                ? round(($weight * ($avg ?? $line['unit_cost']) + $line['qty_good'] * $line['unit_cost'] + $share) / ($weight + $line['qty_good']), 4)
                : ($avg ?? $line['unit_cost']);

            $result[] = [
                'product' => $product,
                'purchase_order_line_id' => $orderLine?->id,
                'qty_good' => $line['qty_good'],
                'qty_damaged' => $line['qty_damaged'],
                'unit_cost' => $line['unit_cost'],
                'freight_share' => $share,
                'qty_on_hand_before' => $onHand,
                'qty_on_hand_after' => round($onHand + $line['qty_good'], 3),
                'avg_cost_before' => $avg,
                'avg_cost_after' => $newAvg,
                'outstanding_after' => $orderLine instanceof PurchaseOrderLine ? round($orderLine->outstandingQty() - $line['qty_good'] - $line['qty_damaged'], 3) : null,
            ];
        }

        return [
            'lines' => $result,
            'freight' => $freight,
            'total_value' => round($acceptedValue + $freight, 2),
            'damaged_value' => round(array_sum(array_map(fn (array $line): float => $line['qty_damaged'] * $line['unit_cost'], $lines)), 2),
        ];
    }

    /**
     * @param  list<array{product_id: int, purchase_order_line_id: int|null, qty_good: float, qty_damaged: float, unit_cost: float}>  $lines
     */
    public function post(User $user, ?PurchaseOrder $order, Supplier $supplier, array $lines, float $freight, string $deliveryReceiptNo, ?string $supplierInvoiceNo): GoodsReceipt
    {
        return DB::transaction(function () use ($user, $order, $supplier, $lines, $freight, $deliveryReceiptNo, $supplierInvoiceNo): GoodsReceipt {
            if ($order !== null) {
                $order = PurchaseOrder::query()->lockForUpdate()->findOrFail($order->id);

                if (! in_array($order->status, PurchaseOrderStatus::receivableCodes(), true)) {
                    throw new BusinessRuleException($order->number.' is '.PurchaseOrderStatus::label($order->status).'; only ordered purchase orders can be received.');
                }
            }

            Product::query()->whereIn('id', array_column($lines, 'product_id'))->lockForUpdate()->get();
            $preview = $this->preview($order, $lines, $freight);

            $receipt = GoodsReceipt::query()->create([
                'number' => $this->numbers->next(DocumentType::GOODS_RECEIPT),
                'purchase_order_id' => $order?->id,
                'supplier_id' => $supplier->id,
                'delivery_receipt_no' => $deliveryReceiptNo,
                'supplier_invoice_no' => $supplierInvoiceNo,
                'freight' => $freight,
                'total_value' => $preview['total_value'],
                'damaged_value' => $preview['damaged_value'],
                'received_by' => $user->id,
            ]);

            foreach ($preview['lines'] as $line) {
                $product = $line['product'];
                $receipt->lines()->create([
                    'purchase_order_line_id' => $line['purchase_order_line_id'],
                    'product_id' => $product->id,
                    'qty_good' => $line['qty_good'],
                    'qty_damaged' => $line['qty_damaged'],
                    'unit_cost' => $line['unit_cost'],
                    'freight_share' => $line['freight_share'],
                    'qty_on_hand_before' => $line['qty_on_hand_before'],
                    'avg_cost_before' => $line['avg_cost_before'],
                    'avg_cost_after' => $line['avg_cost_after'],
                ]);

                if ($line['qty_good'] > 0) {
                    $landed = $line['unit_cost'] + $line['freight_share'] / $line['qty_good'];
                    $this->stock->move($product, StockMovementType::RECEIPT, StockBucket::SELLABLE, $line['qty_good'], $user, $receipt, $receipt->number, $order?->number, round($landed, 4));
                    Product::query()->whereKey($product->id)->update(['average_cost' => $line['avg_cost_after']]);
                }

                if ($line['qty_damaged'] > 0) {
                    $this->stock->move($product, StockMovementType::RECEIPT_DAMAGED, StockBucket::DAMAGED, $line['qty_damaged'], $user, $receipt, $receipt->number, 'Damaged on delivery', $line['unit_cost']);
                }

                if ($line['purchase_order_line_id'] !== null) {
                    PurchaseOrderLine::query()->whereKey($line['purchase_order_line_id'])->incrementEach([
                        'qty_received' => $line['qty_good'],
                        'qty_damaged' => $line['qty_damaged'],
                    ]);
                }
            }

            if ($order !== null) {
                $outstanding = $order->lines()->get()->sum(fn (PurchaseOrderLine $orderLine): float => $orderLine->outstandingQty());
                $order->update(['status' => $outstanding > 0.0005 ? PurchaseOrderStatus::PARTIALLY_RECEIVED : PurchaseOrderStatus::RECEIVED]);
            }

            return $receipt;
        });
    }
}
