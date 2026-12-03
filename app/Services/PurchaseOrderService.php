<?php

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use App\Models\Lookups\DocumentType;
use App\Models\Lookups\PurchaseOrderStatus;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderLine;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class PurchaseOrderService
{
    public function __construct(private DocumentNumberService $numbers) {}

    /**
     * @param  array{supplier_id: int, due_date: string|null, notes: string|null, status: string, lines: list<array{product_id: int, qty_ordered: float, unit_cost: float}>}  $data
     */
    public function create(User $user, array $data): PurchaseOrder
    {
        return DB::transaction(function () use ($user, $data): PurchaseOrder {
            $status = $data['status'];
            $order = PurchaseOrder::query()->create([
                'number' => $this->numbers->next(DocumentType::PURCHASE_ORDER),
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
     * Quantity still expected from open purchase orders, per product.
     *
     * @param  array<int, int>|null  $productIds
     * @return array<int, float>
     */
    public function onOrder(?array $productIds = null): array
    {
        return PurchaseOrderLine::query()
            ->whereHas('purchaseOrder', fn ($query) => $query->whereIn('status', [PurchaseOrderStatus::ORDERED, PurchaseOrderStatus::PARTIALLY_RECEIVED]))
            ->when($productIds !== null, fn ($query) => $query->whereIn('product_id', $productIds))
            ->get()
            ->groupBy('product_id')
            ->map(fn (Collection $lines): float => round($lines->sum(fn (PurchaseOrderLine $line): float => $line->outstandingQty()), 3))
            ->all();
    }

    /**
     * Products below their reorder level with a suggested order up to maximum stock.
     *
     * @return list<array{product: Product, available: float, on_order: float, suggested: float}>
     */
    public function reorderSuggestions(?int $supplierId = null): array
    {
        $products = Product::query()
            ->with(['preferredSupplier', 'category'])
            ->where('is_active', true)
            ->whereRaw('(qty_on_hand - qty_reserved) < reorder_level')
            ->when($supplierId !== null, fn ($query) => $query->where('preferred_supplier_id', $supplierId))
            ->orderBy('name')
            ->get();

        $onOrder = $this->onOrder($products->map(fn (Product $product): int => $product->id)->values()->all());

        return array_values($products->map(function (Product $product) use ($onOrder): array {
            $available = $product->availableQty();
            $ordered = $onOrder[$product->id] ?? 0.0;

            return [
                'product' => $product,
                'available' => $available,
                'on_order' => $ordered,
                'suggested' => max(0.0, round((float) $product->max_stock - $available - $ordered, 3)),
            ];
        })->all());
    }
}
