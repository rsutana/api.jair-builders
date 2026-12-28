<?php

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use App\Models\Lookups\DocumentType;
use App\Models\Lookups\PurchaseOrderStatus;
use App\Models\Product;
use App\Models\ProductStock;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderLine;
use App\Models\StockTransferLine;
use App\Models\Store;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class PurchaseOrderService
{
    public function __construct(private DocumentNumberService $numbers) {}

    /**
     * @param  array{supplier_id: int, due_date: string|null, notes: string|null, status: string, lines: list<array{product_id: int, qty_ordered: float, unit_cost: float}>}  $data
     */
    public function create(User $user, Store $store, array $data): PurchaseOrder
    {
        return DB::transaction(function () use ($user, $store, $data): PurchaseOrder {
            $status = $data['status'];
            $order = PurchaseOrder::query()->create([
                'number' => $this->numbers->next(DocumentType::PURCHASE_ORDER, $store),
                'store_id' => $store->id,
                'supplier_id' => $data['supplier_id'],
                'status' => $status,
                'ordered_at' => $status === PurchaseOrderStatus::ORDERED ? now() : null,
                'due_date' => $data['due_date'],
                'notes' => $data['notes'],
                'created_by' => $user->id,
            ]);

            $this->replaceLines($order, $data['lines']);

            return $order;
        });
    }

    /**
     * @param  array{due_date?: string|null, notes?: string|null, status?: string, lines?: list<array{product_id: int, qty_ordered: float, unit_cost: float}>}  $data
     */
    public function update(PurchaseOrder $order, array $data): PurchaseOrder
    {
        return DB::transaction(function () use ($order, $data): PurchaseOrder {
            if (isset($data['lines'])) {
                if ($order->status !== PurchaseOrderStatus::DRAFT) {
                    throw new BusinessRuleException('Only draft purchase orders can change their lines.');
                }
                $this->replaceLines($order, $data['lines']);
            }

            if (isset($data['status'])) {
                $this->transition($order, $data['status']);
            }

            $order->update(array_intersect_key($data, array_flip(['due_date', 'notes'])));

            return $order;
        });
    }

    private function transition(PurchaseOrder $order, string $to): void
    {
        $allowed = match ($order->status) {
            PurchaseOrderStatus::DRAFT => [PurchaseOrderStatus::ORDERED, PurchaseOrderStatus::CANCELLED],
            PurchaseOrderStatus::ORDERED => [PurchaseOrderStatus::CANCELLED],
            PurchaseOrderStatus::PARTIALLY_RECEIVED => [PurchaseOrderStatus::RECEIVED],
            default => [],
        };

        if ($to === $order->status) {
            return;
        }

        if (! in_array($to, $allowed, true)) {
            throw new BusinessRuleException('A '.PurchaseOrderStatus::label($order->status).' purchase order can’t become '.PurchaseOrderStatus::label($to).'.');
        }

        $order->update([
            'status' => $to,
            'ordered_at' => $to === PurchaseOrderStatus::ORDERED ? now() : $order->ordered_at,
        ]);
    }

    /**
     * @param  list<array{product_id: int, qty_ordered: float, unit_cost: float}>  $lines
     */
    private function replaceLines(PurchaseOrder $order, array $lines): void
    {
        $order->lines()->delete();

        foreach ($lines as $line) {
            $order->lines()->create($line);
        }

        $order->update(['total' => round(array_sum(array_map(fn (array $line): float => $line['qty_ordered'] * $line['unit_cost'], $lines)), 2)]);
    }

    /**
     * Quantity still coming in, from open purchase orders and from transfers on their way: by store, then by product.
     *
     * @param  list<int>  $storeIds
     * @return array<int, array<int, float>>
     */
    public function onOrder(array $storeIds): array
    {
        $incoming = [];

        PurchaseOrderLine::query()
            ->with('purchaseOrder')
            ->whereHas('purchaseOrder', fn (Builder $query) => $query
                ->whereIn('store_id', $storeIds)
                ->whereIn('status', [PurchaseOrderStatus::ORDERED, PurchaseOrderStatus::PARTIALLY_RECEIVED]))
            ->get()
            ->each(function (PurchaseOrderLine $line) use (&$incoming): void {
                $storeId = $line->purchaseOrder->store_id;
                $incoming[$storeId][$line->product_id] = round(($incoming[$storeId][$line->product_id] ?? 0) + $line->outstandingQty(), 3);
            });

        StockTransferLine::query()
            ->inTransit()
            ->with('transfer')
            ->whereHas('transfer', fn (Builder $query) => $query->whereIn('to_store_id', $storeIds))
            ->get()
            ->each(function (StockTransferLine $line) use (&$incoming): void {
                $storeId = $line->transfer->to_store_id;
                $incoming[$storeId][$line->product_id] = round(($incoming[$storeId][$line->product_id] ?? 0) + (float) $line->qty_sent, 3);
            });

        return $incoming;
    }

    /**
     * Products below a store's reorder level with a suggested order up to its maximum stock, one row per store.
     *
     * @param  list<int>  $storeIds
     * @return list<array{product: Product, store: Store, available: float, on_order: float, suggested: float}>
     */
    public function reorderSuggestions(array $storeIds, ?int $supplierId = null): array
    {
        $stocks = ProductStock::query()
            ->with(['store', 'product.preferredSupplier', 'product.category'])
            ->inStores($storeIds)
            ->whereRaw('(qty_on_hand - qty_reserved) < reorder_level')
            ->whereHas('product', fn (Builder $query) => $query
                ->where('is_active', true)
                ->when($supplierId !== null, fn (Builder $product) => $product->where('preferred_supplier_id', $supplierId)))
            ->get()
            ->sortBy([
                fn (ProductStock $a, ProductStock $b): int => strcasecmp($a->product->name, $b->product->name),
                fn (ProductStock $a, ProductStock $b): int => $a->store_id <=> $b->store_id,
            ]);

        $onOrder = $this->onOrder($storeIds);

        return array_values($stocks->map(function (ProductStock $stock) use ($onOrder): array {
            $ordered = $onOrder[$stock->store_id][$stock->product_id] ?? 0.0;

            return [
                // A copy: the same product in two stores is one shared object.
                'product' => (clone $stock->product)->useStock(new Collection([$stock])),
                'store' => $stock->store,
                'available' => $stock->availableQty(),
                'on_order' => $ordered,
                'suggested' => max(0.0, round((float) $stock->max_stock - $stock->availableQty() - $ordered, 3)),
            ];
        })->all());
    }
}
