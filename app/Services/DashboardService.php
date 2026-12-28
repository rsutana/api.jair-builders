<?php

namespace App\Services;

use App\Models\CustomerPayment;
use App\Models\Lookups\AuthorizationAction;
use App\Models\Lookups\PaymentMethod;
use App\Models\Lookups\PurchaseOrderStatus;
use App\Models\Lookups\SaleStatus;
use App\Models\Lookups\TransferStatus;
use App\Models\OwnerAuthorization;
use App\Models\Product;
use App\Models\ProductStock;
use App\Models\PurchaseOrder;
use App\Models\Sale;
use App\Models\SaleLine;
use App\Models\StockTransfer;
use App\Models\Store;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

class DashboardService
{
    public function __construct(
        private SalesFigures $figures,
        private PurchaseOrderService $orders,
        private ReportService $reports,
    ) {}

    /**
     * Without `$seesCost`, profit, margin and stock value are null.
     *
     * @param  list<int>  $storeIds
     * @return array<string, mixed>
     */
    public function summary(string $range, array $storeIds, bool $seesCost): array
    {
        $today = CarbonImmutable::today();
        [$from, $label] = match ($range) {
            'week' => [$today->subDays(6), 'Last 7 days'],
            'mtd' => [$today->startOfMonth(), 'Month to date'],
            default => [$today, 'Today'],
        };

        $totals = $this->figures->totals($from, $today, $storeIds);
        $weekLines = $this->figures->lines($today->subDays(6), $today, $storeIds);
        $products = Product::query()->withStockIn($storeIds)->where('is_active', true)->get();

        return [
            'range' => $range,
            'range_label' => $label.' · '.($from->equalTo($today) ? $today->format('l, M j') : $from->format('M j').' – '.$today->format('M j')),
            'kpis' => [
                'net_sales' => $totals['net'],
                'sales_count' => $totals['count'],
                'gross_profit' => $seesCost ? $totals['profit'] : null,
                'margin_pct' => $seesCost ? $totals['margin'] : null,
                'inventory_value' => $seesCost ? round((float) $products->sum(fn (Product $p): float => (float) $p->qty_valued * (float) ($p->average_cost ?? 0)), 2) : null,
                'product_count' => $products->count(),
                'low_count' => $products->filter(fn (Product $p): bool => $p->average_cost !== null && $p->isLowStock())->count(),
                'out_count' => $products->filter(fn (Product $p): bool => $p->average_cost !== null && $p->isOutOfStock())->count(),
            ],
            'daily' => array_map(function (int $back) use ($today, $weekLines): array {
                $day = $today->subDays($back);

                return [
                    'date' => $day->toDateString(),
                    'label' => $day->format('D j'),
                    'net' => round((float) $weekLines->where('date', $day->toDateString())->sum('net'), 2),
                    'is_today' => $back === 0,
                ];
            }, range(6, 0)),
            'attention' => $this->attention($today, $storeIds),
            'reorder' => array_map(fn (array $row): array => [
                'product_id' => $row['product']->id,
                'store' => count($storeIds) > 1 ? ['id' => $row['store']->id, 'name' => $row['store']->name] : null,
                'sku' => $row['product']->sku,
                'name' => $row['product']->name,
                'unit' => $row['product']->unit,
                'available' => $row['available'],
                'reorder_level' => (float) $row['product']->reorder_level,
                'on_order' => $row['on_order'],
            ], array_slice($this->orders->reorderSuggestions($storeIds), 0, 6)),
            'by_store' => array_map(fn (array $row): array => $seesCost ? $row : [...$row, 'profit' => null, 'stock_value' => null], count($storeIds) > 1 ? $this->reports->storeFigures($from, $today, $storeIds) : []),
            'collected_today' => $this->collectedToday($today, $storeIds),
            'top_sellers' => $weekLines->groupBy('product_id')
                ->map(fn ($lines): array => ['name' => (string) $lines->first()['name'], 'net' => round((float) $lines->sum('net'), 2)])
                ->sortByDesc('net')->take(5)->values()->all(),
        ];
    }

    /**
     * Badge counts for the back-office menu.
     *
     * @param  list<int>  $storeIds
     * @return array{stock: int, purchasing: int, transfers: int}
     */
    public function navCounts(array $storeIds): array
    {
        return [
            'stock' => Product::query()->where('is_active', true)->whereNotNull('average_cost')
                ->whereHas('stocks', fn (Builder $query) => $query->whereIn('store_id', $storeIds)->whereRaw('(qty_on_hand - qty_reserved) < reorder_level'))->count(),
            'purchasing' => PurchaseOrder::query()->inStores($storeIds)->whereIn('status', [PurchaseOrderStatus::ORDERED, PurchaseOrderStatus::PARTIALLY_RECEIVED])->whereDate('due_date', '<=', today())->count(),
            'transfers' => StockTransfer::query()->where('status', TransferStatus::IN_TRANSIT)->whereIn('to_store_id', $storeIds)->count(),
        ];
    }

    /**
     * @param  list<int>  $storeIds
     * @return list<array{tag: string, tone: string, title: string, sub: string, link: string}>
     */
    private function attention(CarbonImmutable $today, array $storeIds): array
    {
        $items = [];
        $in = fn (?Store $store): string => count($storeIds) > 1 && $store !== null ? $store->name.' · ' : '';

        $overrides = OwnerAuthorization::query()->inStores($storeIds)->with(['requester', 'usedFor', 'store'])->whereNotNull('used_at')
            ->whereColumn('requested_by', '!=', 'authorized_by')->whereDate('created_at', $today)->latest('id')->limit(4)->get();

        foreach ($overrides as $auth) {
            $items[] = ['tag' => 'Override', 'tone' => 'warning', 'title' => AuthorizationAction::label($auth->action).' · '.($auth->usedFor?->getAttribute('number') ?? ''), 'sub' => $in($auth->store).$auth->requester->name.' · '.$auth->reason.' · '.$auth->created_at?->format('H:i'), 'link' => '/reports/overrides'];
        }

        $overStock = SaleLine::query()->with(['product', 'sale.store'])->where('is_over_stock', true)
            ->whereHas('sale', fn ($query) => $query->whereIn('store_id', $storeIds)->whereDate('created_at', $today)->where('status', SaleStatus::COMPLETED))->limit(3)->get();

        foreach ($overStock as $line) {
            $items[] = ['tag' => 'Count', 'tone' => 'warning', 'title' => 'Sold '.$line->product->name.' over stock', 'sub' => $in($line->sale->store).'Count is off; check the rack · '.$line->sale->number, 'link' => '/stock/onhand?sort=qty_on_hand'];
        }

        $damaged = ProductStock::query()->inStores($storeIds)->where('qty_damaged', '>', 0)->distinct()->count('product_id');

        if ($damaged > 0) {
            $items[] = ['tag' => 'Damaged', 'tone' => 'error', 'title' => "{$damaged} product(s) waiting in Damaged", 'sub' => 'Write off or return to supplier', 'link' => '/stock/damaged'];
        }

        $due = PurchaseOrder::query()->inStores($storeIds)->with(['supplier', 'lines', 'store'])->whereIn('status', [PurchaseOrderStatus::ORDERED, PurchaseOrderStatus::PARTIALLY_RECEIVED])
            ->whereDate('due_date', '<=', $today)->orderBy('due_date')->limit(3)->get();

        foreach ($due as $order) {
            $items[] = ['tag' => 'Delivery', 'tone' => 'info', 'title' => $order->number.' due '.($order->due_date?->isSameDay($today) ? 'today' : $order->due_date?->format('M j')), 'sub' => $in($order->store).$order->supplier->name.' · '.$order->lines->count().' lines', 'link' => '/purchasing/receive/'.$order->id];
        }

        $waiting = StockTransfer::query()->with(['fromStore', 'toStore'])->withCount('lines')
            ->where('status', TransferStatus::IN_TRANSIT)->whereIn('to_store_id', $storeIds)->oldest('id')->limit(3)->get();

        foreach ($waiting as $transfer) {
            $items[] = ['tag' => 'Transfer', 'tone' => 'info', 'title' => "{$transfer->number} on its way to {$transfer->toStore->name}", 'sub' => "From {$transfer->fromStore->name} · {$transfer->lines_count} lines · sent {$transfer->created_at?->format('M j')}", 'link' => '/transfers'];
        }

        $incomplete = StockTransfer::query()->with(['fromStore', 'toStore'])->betweenStores($storeIds)
            ->where('status', TransferStatus::RECEIVED)
            ->where('closed_at', '>=', $today->subDays(6))
            ->whereHas('lines', fn (Builder $query) => $query->whereRaw('qty_received + qty_damaged < qty_sent'))
            ->latest('id')->limit(3)->get();

        foreach ($incomplete as $transfer) {
            $items[] = ['tag' => 'Missing', 'tone' => 'error', 'title' => "{$transfer->number} arrived with missing items", 'sub' => "{$transfer->fromStore->name} to {$transfer->toStore->name} · {$transfer->closing_note}", 'link' => '/reports/transfers'];
        }

        return $items;
    }

    /**
     * @param  list<int>  $storeIds
     * @return array{rows: list<array{label: string, amount: float}>, total: float}
     */
    private function collectedToday(CarbonImmutable $today, array $storeIds): array
    {
        $sales = Sale::query()->inStores($storeIds)->where('status', SaleStatus::COMPLETED)->whereDate('created_at', $today)->get();
        $rows = [];

        foreach (PaymentMethod::cached()->filter(fn (PaymentMethod $method): bool => $method->is_pos) as $method) {
            $rows[] = ['label' => $method->isCharge() ? 'Charged to accounts' : $method->name, 'amount' => round((float) $sales->where('payment_method', $method->code)->sum('total'), 2)];
        }

        $rows[] = ['label' => 'Account payments received', 'amount' => round((float) CustomerPayment::query()->inStores($storeIds)->whereDate('created_at', $today)->sum('amount'), 2)];

        return ['rows' => $rows, 'total' => round((float) $sales->sum('total'), 2)];
    }
}
