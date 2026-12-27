<?php

namespace App\Services;

use App\Models\CustomerPayment;
use App\Models\Lookups\AuthorizationAction;
use App\Models\Lookups\PaymentMethod;
use App\Models\Lookups\PurchaseOrderStatus;
use App\Models\Lookups\SaleStatus;
use App\Models\OwnerAuthorization;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\Sale;
use App\Models\SaleLine;
use Carbon\CarbonImmutable;

class DashboardService
{
    public function __construct(
        private SalesFigures $figures,
        private PurchaseOrderService $orders,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function summary(string $range): array
    {
        $today = CarbonImmutable::today();
        [$from, $label] = match ($range) {
            'week' => [$today->subDays(6), 'Last 7 days'],
            'mtd' => [$today->startOfMonth(), 'Month to date'],
            default => [$today, 'Today'],
        };

        $totals = $this->figures->totals($from, $today);
        $weekLines = $this->figures->lines($today->subDays(6), $today);
        $products = Product::query()->where('is_active', true)->get();

        return [
            'range' => $range,
            'range_label' => $label.' · '.($from->equalTo($today) ? $today->format('l, M j') : $from->format('M j').' – '.$today->format('M j')),
            'kpis' => [
                'net_sales' => $totals['net'],
                'sales_count' => $totals['count'],
                'gross_profit' => $totals['profit'],
                'margin_pct' => $totals['margin'],
                'inventory_value' => round((float) $products->sum(fn (Product $p): float => max(0.0, (float) $p->qty_on_hand) * (float) ($p->average_cost ?? 0)), 2),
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
            'attention' => $this->attention($today),
            'reorder' => array_map(fn (array $row): array => [
                'product_id' => $row['product']->id,
                'sku' => $row['product']->sku,
                'name' => $row['product']->name,
                'unit' => $row['product']->unit,
                'available' => $row['available'],
                'reorder_level' => (float) $row['product']->reorder_level,
                'on_order' => $row['on_order'],
            ], array_slice($this->orders->reorderSuggestions(), 0, 6)),
            'collected_today' => $this->collectedToday($today),
            'top_sellers' => $weekLines->groupBy('product_id')
                ->map(fn ($lines): array => ['name' => (string) $lines->first()['name'], 'net' => round((float) $lines->sum('net'), 2)])
                ->sortByDesc('net')->take(5)->values()->all(),
        ];
    }

    /**
     * Badge counts for the back-office menu.
     *
     * @return array{stock: int, purchasing: int}
     */
    public function navCounts(): array
    {
        return [
            'stock' => Product::query()->where('is_active', true)->whereNotNull('average_cost')->whereRaw('(qty_on_hand - qty_reserved) < reorder_level')->count(),
            'purchasing' => PurchaseOrder::query()->whereIn('status', [PurchaseOrderStatus::ORDERED, PurchaseOrderStatus::PARTIALLY_RECEIVED])->whereDate('due_date', '<=', today())->count(),
        ];
    }

    /**
     * @return list<array{tag: string, tone: string, title: string, sub: string, link: string}>
     */
    private function attention(CarbonImmutable $today): array
    {
        $items = [];

        $overrides = OwnerAuthorization::query()->with(['requester', 'usedFor'])->whereNotNull('used_at')
            ->whereColumn('requested_by', '!=', 'authorized_by')->whereDate('created_at', $today)->latest('id')->limit(4)->get();

        foreach ($overrides as $auth) {
            $items[] = ['tag' => 'Override', 'tone' => 'warning', 'title' => AuthorizationAction::label($auth->action).' · '.($auth->usedFor?->getAttribute('number') ?? ''), 'sub' => $auth->requester->name.' · '.$auth->reason.' · '.$auth->created_at?->format('H:i'), 'link' => '/reports/overrides'];
        }

        $overStock = SaleLine::query()->with(['product', 'sale'])->where('is_over_stock', true)
            ->whereHas('sale', fn ($query) => $query->whereDate('created_at', $today)->where('status', SaleStatus::COMPLETED))->limit(3)->get();

        foreach ($overStock as $line) {
            $items[] = ['tag' => 'Count', 'tone' => 'warning', 'title' => 'Sold '.$line->product->name.' over stock', 'sub' => 'Count is off; check the rack · '.$line->sale->number, 'link' => '/stock/onhand?sort=qty_on_hand'];
        }

        $damaged = Product::query()->where('qty_damaged', '>', 0)->count();

        if ($damaged > 0) {
            $items[] = ['tag' => 'Damaged', 'tone' => 'error', 'title' => "{$damaged} product(s) waiting in Damaged", 'sub' => 'Write off or return to supplier', 'link' => '/stock/damaged'];
        }

        $due = PurchaseOrder::query()->with(['supplier', 'lines'])->whereIn('status', [PurchaseOrderStatus::ORDERED, PurchaseOrderStatus::PARTIALLY_RECEIVED])
            ->whereDate('due_date', '<=', $today)->orderBy('due_date')->limit(3)->get();

        foreach ($due as $order) {
            $items[] = ['tag' => 'Delivery', 'tone' => 'info', 'title' => $order->number.' due '.($order->due_date?->isSameDay($today) ? 'today' : $order->due_date?->format('M j')), 'sub' => $order->supplier->name.' · '.$order->lines->count().' lines', 'link' => '/purchasing/receive/'.$order->id];
        }

        return $items;
    }

    /**
     * @return array{rows: list<array{label: string, amount: float}>, total: float}
     */
    private function collectedToday(CarbonImmutable $today): array
    {
        $sales = Sale::query()->where('status', SaleStatus::COMPLETED)->whereDate('created_at', $today)->get();
        $rows = [];

        foreach (PaymentMethod::cached()->filter(fn (PaymentMethod $method): bool => $method->is_pos) as $method) {
            $rows[] = ['label' => $method->isCharge() ? 'Charged to accounts' : $method->name, 'amount' => round((float) $sales->where('payment_method', $method->code)->sum('total'), 2)];
        }

        $rows[] = ['label' => 'Account payments received', 'amount' => round((float) CustomerPayment::query()->whereDate('created_at', $today)->sum('amount'), 2)];

        return ['rows' => $rows, 'total' => round((float) $sales->sum('total'), 2)];
    }
}
