<?php

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use App\Models\Category;
use App\Models\Customer;
use App\Models\GoodsReceipt;
use App\Models\Lookups\AuthorizationAction;
use App\Models\Lookups\PaymentMethod;
use App\Models\Lookups\PurchaseOrderStatus;
use App\Models\Lookups\SaleStatus;
use App\Models\Lookups\TransferStatus;
use App\Models\OwnerAuthorization;
use App\Models\Product;
use App\Models\ProductStock;
use App\Models\PurchaseOrderLine;
use App\Models\Sale;
use App\Models\StockTransfer;
use App\Models\StockTransferLine;
use App\Models\Store;
use App\Models\Supplier;
use Carbon\CarbonImmutable;

/**
 * The report library. Every report answers the same shape so the screen and the CSV export
 * render any of them: columns (with a type), rows keyed by column, totals, KPIs and a note.
 * Figures cover the stores given; with several, reports that list single records name the store.
 */
class ReportService
{
    /**
     * `for_stores`: only of use when the company has several stores.
     *
     * @var array<string, array{group: string, title: string, periodic: bool, icon: string, for_stores?: bool}>
     */
    public const LIBRARY = [
        'sales-summary' => ['group' => 'Sales', 'title' => 'Sales summary', 'periodic' => true, 'icon' => 'i-lucide-receipt-text'],
        'stores' => ['group' => 'Sales', 'title' => 'Sales by store', 'periodic' => true, 'icon' => 'i-lucide-store', 'for_stores' => true, 'needs_cost' => true],
        'gross-profit' => ['group' => 'Profit', 'title' => 'Gross profit by category', 'periodic' => true, 'icon' => 'i-lucide-trending-up', 'needs_cost' => true],
        'inventory-valuation' => ['group' => 'Inventory', 'title' => 'Inventory valuation', 'periodic' => false, 'icon' => 'i-lucide-warehouse', 'needs_cost' => true],
        'reorder' => ['group' => 'Inventory', 'title' => 'Low stock and reorder', 'periodic' => false, 'icon' => 'i-lucide-package-minus'],
        'transfers' => ['group' => 'Inventory', 'title' => 'Stock transfers', 'periodic' => true, 'icon' => 'i-lucide-arrow-left-right', 'for_stores' => true],
        'overrides' => ['group' => 'Control', 'title' => 'Overrides and voids', 'periodic' => true, 'icon' => 'i-lucide-shield-alert'],
        'receivables-aging' => ['group' => 'Customers', 'title' => 'Receivables aging', 'periodic' => false, 'icon' => 'i-lucide-calendar-clock', 'needs_cost' => true],
        'purchases' => ['group' => 'Purchasing', 'title' => 'Purchases by supplier', 'periodic' => true, 'icon' => 'i-lucide-truck', 'needs_cost' => true],
    ];

    public function __construct(
        private SalesFigures $figures,
        private PurchaseOrderService $orders,
        private StockTransferService $transfers,
    ) {}

    /**
     * The reports worth showing: those about stores only when there are several.
     *
     * @return list<array<string, mixed>>
     */
    public function library(bool $seesCost): array
    {
        $hasStores = Store::query()->count() > 1;
        $reports = array_filter(self::LIBRARY, fn (array $meta): bool => ($hasStores || ! ($meta['for_stores'] ?? false)) && ($seesCost || ! ($meta['needs_cost'] ?? false)));

        return array_map(fn (string $key, array $meta): array => ['key' => $key, ...$meta], array_keys($reports), array_values($reports));
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable, 2: string}
     */
    public function period(string $period, ?string $from = null, ?string $to = null): array
    {
        $today = CarbonImmutable::today();

        return match ($period) {
            'today' => [$today, $today, 'Today'],
            'week' => [$today->subDays(6), $today, 'Last 7 days · '.$today->subDays(6)->format('M j').' – '.$today->format('M j')],
            'mtd' => [$today->startOfMonth(), $today, 'Month to date · '.$today->startOfMonth()->format('M j').' – '.$today->format('M j')],
            'last-month' => [$today->subMonthNoOverflow()->startOfMonth(), $today->subMonthNoOverflow()->endOfMonth(), $today->subMonthNoOverflow()->format('F Y')],
            'custom' => (function () use ($from, $to): array {
                $start = CarbonImmutable::parse((string) $from)->startOfDay();
                $end = CarbonImmutable::parse((string) $to)->startOfDay();

                if ($end->lt($start) || $start->diffInDays($end) > 366) {
                    throw new BusinessRuleException('Pick a date range of up to one year.');
                }

                return [$start, $end, $start->format('M j, Y').' – '.$end->format('M j, Y')];
            })(),
            default => throw new BusinessRuleException('Unknown period.'),
        };
    }

    /**
     * @param  list<int>  $storeIds
     * @return array<string, mixed>
     */
    public function build(string $report, array $storeIds, bool $seesCost, string $period = 'week', ?string $from = null, ?string $to = null): array
    {
        $meta = self::LIBRARY[$report] ?? throw new BusinessRuleException('Unknown report.');
        [$start, $end, $label] = $this->period($period, $from, $to);

        $body = match ($report) {
            'sales-summary' => $this->salesSummary($start, $end, $storeIds),
            'stores' => $this->byStore($start, $end, $storeIds),
            'gross-profit' => $this->grossProfit($start, $end, $storeIds),
            'inventory-valuation' => $this->valuation($storeIds),
            'reorder' => $this->reorder($storeIds),
            'transfers' => $this->transfers($start, $end, $storeIds, $seesCost),
            'overrides' => $this->overrides($start, $end, $storeIds),
            'receivables-aging' => $this->aging($storeIds),
            'purchases' => $this->purchases($start, $end, $storeIds),
        };

        return [
            'key' => $report,
            ...$meta,
            'period' => $meta['periodic'] ? $period : null,
            'period_label' => $meta['periodic'] ? $label : 'As of '.now()->format('M j, g:i A'),
            ...$body,
        ];
    }

    /**
     * @param  list<int>  $storeIds
     * @return array<string, mixed>
     */
    private function salesSummary(CarbonImmutable $from, CarbonImmutable $to, array $storeIds): array
    {
        $byDay = $from->diffInDays($to) <= 31;
        $sales = Sale::query()->inStores($storeIds)->where('status', SaleStatus::COMPLETED)->whereBetween('created_at', [$from->startOfDay(), $to->endOfDay()])->get();
        $lines = $this->figures->lines($from, $to, $storeIds);
        $rows = [];
        $cursor = $from;

        while ($cursor->lte($to)) {
            $next = $byDay ? $cursor->addDay() : $cursor->addWeek();
            $inRange = fn (string $date): bool => $date >= $cursor->toDateString() && $date < $next->toDateString();
            $daySales = $sales->filter(fn (Sale $sale): bool => $inRange($sale->created_at?->toDateString() ?? ''));
            $net = (float) $lines->filter(fn (array $line): bool => $inRange($line['date']))->sum('net');
            $gross = (float) $daySales->sum(fn (Sale $sale): float => (float) $sale->total - (float) $sale->vat_total + (float) $sale->discount_total);
            $discounts = (float) $daySales->sum('discount_total');

            $rows[] = [
                'period' => $byDay ? $cursor->format('D M j') : $cursor->format('M j').' – '.$next->subDay()->min($to)->format('M j'),
                'sales' => $daySales->count(),
                'gross' => round($gross, 2),
                'discounts' => round($discounts, 2),
                'returns' => round(max(0, $gross - $discounts - $net), 2),
                'net' => round($net, 2),
                'vat' => round((float) $daySales->sum('vat_total'), 2),
            ];
            $cursor = $next;
        }

        $totals = $this->sum($rows, ['sales', 'gross', 'discounts', 'returns', 'net', 'vat']);

        return [
            'description' => 'Gross sales less discounts and returns, excluding VAT, with VAT and the number of sales.',
            'columns' => [
                $this->col('period', 'Period', 'text'), $this->col('sales', 'Sales', 'int'), $this->col('gross', 'Gross sales', 'money'),
                $this->col('discounts', 'Discounts', 'money'), $this->col('returns', 'Returns', 'money'), $this->col('net', 'Net sales', 'money', true),
                $this->col('vat', 'VAT', 'money'),
            ],
            'rows' => $rows,
            'totals' => ['period' => 'Total', ...$totals],
            'kpis' => [
                $this->kpi('Net sales', $totals['net'], 'money', 'i-lucide-receipt-text'),
                $this->kpi('Sales', $totals['sales'], 'int', 'i-lucide-shopping-cart'),
                $this->kpi('Average sale', $totals['sales'] ? round($totals['net'] / $totals['sales'], 2) : 0, 'money', 'i-lucide-calculator'),
                $this->kpi('Discounts given', $totals['discounts'], 'money', 'i-lucide-badge-percent', 'warning'),
            ],
            'note' => 'Net sales match the dashboard for the same period. Voided sales are excluded.',
        ];
    }

    /**
     * @param  list<int>  $storeIds
     * @return array<string, mixed>
     */
    private function grossProfit(CarbonImmutable $from, CarbonImmutable $to, array $storeIds): array
    {
        $lines = $this->figures->lines($from, $to, $storeIds);
        $rows = Category::query()->orderBy('sort_order')->get()->map(function (Category $category) use ($lines): array {
            $mine = $lines->where('category_id', $category->id);
            $net = round((float) $mine->sum('net'), 2);
            $cost = round((float) $mine->sum('cost'), 2);
            $profit = round($net - $cost, 2);

            return [
                'category' => $category->name, 'net' => $net, 'cost' => $cost, 'profit' => $profit,
                'margin' => $net > 0 ? round($profit / $net * 100, 1) : null,
                'markup' => $cost > 0 ? round($profit / $cost * 100, 1) : null,
            ];
        })->filter(fn (array $row): bool => $row['net'] > 0)->values()->all();

        $totals = $this->sum($rows, ['net', 'cost', 'profit']);
        $totals['margin'] = $totals['net'] > 0 ? round($totals['profit'] / $totals['net'] * 100, 1) : null;
        $totals['markup'] = $totals['cost'] > 0 ? round($totals['profit'] / $totals['cost'] * 100, 1) : null;

        return [
            'description' => 'Net sales, cost of goods sold and gross profit. Not net profit: rent, wages and utilities aren’t included.',
            'columns' => [
                $this->col('category', 'Category', 'text'), $this->col('net', 'Net sales', 'money'), $this->col('cost', 'Cost of goods', 'money'),
                $this->col('profit', 'Gross profit', 'money', true), $this->col('margin', 'Margin', 'pct'), $this->col('markup', 'Markup', 'pct'),
            ],
            'rows' => $rows,
            'totals' => ['category' => 'Total', ...$totals],
            'kpis' => [
                $this->kpi('Net sales', $totals['net'], 'money', 'i-lucide-receipt-text'),
                $this->kpi('Gross profit', $totals['profit'], 'money', 'i-lucide-trending-up', 'success'),
                $this->kpi('Gross margin', $totals['margin'], 'pct', 'i-lucide-percent'),
                $this->kpi('Markup', $totals['markup'], 'pct', 'i-lucide-tag'),
            ],
            'note' => 'Margin = gross profit ÷ net sales. Markup = gross profit ÷ cost. Cost is the moving average cost at the time of sale.',
        ];
    }

    /**
     * @param  list<int>  $storeIds
     * @return array<string, mixed>
     */
    private function valuation(array $storeIds): array
    {
        $products = Product::query()->withStockIn($storeIds)->where('is_active', true)->where('qty_valued', '>', 0)->orderBy('name')->get();
        $total = (float) $products->sum(fn (Product $product): float => (float) $product->qty_valued * (float) ($product->average_cost ?? 0));
        $inTransit = $this->transfers->inTransitValue($storeIds);
        $rows = $products->map(fn (Product $product): array => [
            'product' => $product->name,
            'sku' => $product->sku,
            'on_hand' => (float) $product->qty_valued,
            'unit' => $product->unit,
            'cost' => $product->average_cost !== null ? (float) $product->average_cost : null,
            'value' => round((float) $product->qty_valued * (float) ($product->average_cost ?? 0), 2),
            'share' => $total > 0 ? round((float) $product->qty_valued * (float) ($product->average_cost ?? 0) / $total * 100, 1) : null,
        ])->sortByDesc('value')->values()->all();

        return [
            'description' => 'Quantity on hand × moving average cost. Damaged units are excluded.',
            'columns' => [
                $this->col('product', 'Product', 'text'), $this->col('on_hand', 'On hand', 'qty'), $this->col('cost', 'Average cost', 'money'),
                $this->col('value', 'Value', 'money', true), $this->col('share', 'Share', 'pct'),
            ],
            'rows' => $rows,
            'totals' => ['product' => 'Total', 'value' => round($total, 2)],
            'kpis' => [
                $this->kpi('Value at average cost', round($total, 2), 'money', 'i-lucide-warehouse'),
                $this->kpi('Products in stock', count($rows), 'int', 'i-lucide-boxes'),
                $this->kpi('Largest', $rows[0]['product'] ?? '—', 'text', 'i-lucide-trophy'),
                ...($inTransit > 0 ? [$this->kpi('On the way here', $inTransit, 'money', 'i-lucide-arrow-left-right')] : []),
            ],
            'note' => 'Never valued at the latest purchase price.'.($inTransit > 0 ? ' Stock on its way between stores is not in the total.' : ''),
        ];
    }

    /**
     * @param  list<int>  $storeIds
     * @return array<string, mixed>
     */
    private function reorder(array $storeIds): array
    {
        $rows = array_map(fn (array $row): array => [
            'product' => $row['product']->name,
            'store' => $row['store']->name,
            'available' => $row['available'],
            'unit' => $row['product']->unit,
            'reorder_at' => (float) $row['product']->reorder_level,
            'max_stock' => (float) $row['product']->max_stock,
            'on_order' => $row['on_order'],
            'suggested' => $row['suggested'],
            'supplier' => $row['product']->preferredSupplier->name ?? '—',
            'tone' => $row['available'] <= 0 ? 'error' : 'warning',
        ], $this->orders->reorderSuggestions($storeIds));

        return [
            'description' => 'Products whose available quantity is below the reorder level, with a suggested order up to maximum stock.',
            'columns' => [
                $this->col('product', 'Product', 'text'), ...$this->storeColumn($storeIds), $this->col('available', 'Available', 'qty', true), $this->col('reorder_at', 'Reorder at', 'qty'),
                $this->col('max_stock', 'Max stock', 'qty'), $this->col('on_order', 'On order', 'qty'), $this->col('suggested', 'Suggested order', 'qty', true),
                $this->col('supplier', 'Supplier', 'text'),
            ],
            'rows' => $rows,
            'totals' => null,
            'kpis' => [
                $this->kpi('Out of stock', count(array_filter($rows, fn (array $row): bool => $row['available'] <= 0)), 'int', 'i-lucide-package-x', 'error'),
                $this->kpi('Below reorder level', count(array_filter($rows, fn (array $row): bool => $row['available'] > 0)), 'int', 'i-lucide-package-minus', 'warning'),
                $this->kpi('Already on order', count(array_filter($rows, fn (array $row): bool => $row['on_order'] > 0)), 'int', 'i-lucide-truck'),
            ],
            'note' => 'Suggested order = maximum stock − available − already on order.'.(count($storeIds) > 1 ? ' Transfers on their way count as on order.' : ''),
        ];
    }

    /**
     * @param  list<int>  $storeIds
     * @return array<string, mixed>
     */
    private function overrides(CarbonImmutable $from, CarbonImmutable $to, array $storeIds): array
    {
        $rows = OwnerAuthorization::query()
            ->with(['requester', 'authorizer', 'usedFor', 'store'])
            ->inStores($storeIds)
            ->whereNotNull('used_at')
            ->whereBetween('created_at', [$from->startOfDay(), $to->endOfDay()])
            ->latest('id')
            ->get()
            ->map(fn (OwnerAuthorization $auth): array => [
                'when' => $auth->created_at?->format('M j H:i'),
                'store' => $auth->store->name,
                'action' => AuthorizationAction::label($auth->action),
                'document' => $auth->usedFor?->getAttribute('number') ?? '—',
                'clerk' => $auth->requester->name,
                'authorized_by' => $auth->authorizer->name,
                'reason' => $auth->reason,
                'amount' => $auth->amount !== null ? (float) $auth->amount : null,
            ])->values()->all();

        $voids = Sale::query()->inStores($storeIds)->where('status', SaleStatus::VOIDED)->whereBetween('voided_at', [$from->startOfDay(), $to->endOfDay()])->count();

        return [
            'description' => 'Every action an Owner approved, with who asked, who approved and the reason.',
            'columns' => [
                $this->col('when', 'When', 'text'), ...$this->storeColumn($storeIds), $this->col('action', 'Action', 'text', true), $this->col('document', 'Document', 'text'),
                $this->col('clerk', 'Requested by', 'text'), $this->col('authorized_by', 'Approved by', 'text'), $this->col('reason', 'Reason', 'text'),
                $this->col('amount', 'Amount', 'money'),
            ],
            'rows' => $rows,
            'totals' => ['when' => 'Total', 'amount' => round((float) array_sum(array_column($rows, 'amount')), 2)],
            'kpis' => [
                $this->kpi('Authorizations', count($rows), 'int', 'i-lucide-shield-check'),
                $this->kpi('Value affected', round((float) array_sum(array_column($rows, 'amount')), 2), 'money', 'i-lucide-banknote'),
                $this->kpi('Voided sales', $voids, 'int', 'i-lucide-ban', $voids ? 'warning' : 'success'),
            ],
            'note' => 'Three wrong PINs in a row lock the pad for 5 minutes.',
        ];
    }

    /**
     * @param  list<int>  $storeIds
     * @return array<string, mixed>
     */
    private function aging(array $storeIds): array
    {
        $today = CarbonImmutable::today();
        $rows = Customer::query()->where('credit_limit', '>', 0)->orWhereHas('sales', fn ($query) => $query->where('balance_due', '>', 0))->orderBy('name')->get()
            ->map(function (Customer $customer) use ($today, $storeIds): array {
                $buckets = ['current' => 0.0, 'late_30' => 0.0, 'late_60' => 0.0, 'late_over' => 0.0];
                Sale::query()->inStores($storeIds)->where('customer_id', $customer->id)->where('status', SaleStatus::COMPLETED)->whereIn('payment_method', PaymentMethod::chargeCodes())->where('balance_due', '>', 0)->get()
                    ->each(function (Sale $sale) use (&$buckets, $today): void {
                        $late = $sale->due_date !== null ? (int) $sale->due_date->diffInDays($today, false) : 0;
                        $key = match (true) {
                            $late <= 0 => 'current',
                            $late <= 30 => 'late_30',
                            $late <= 60 => 'late_60',
                            default => 'late_over',
                        };
                        $buckets[$key] += (float) $sale->balance_due;
                    });

                return ['customer' => $customer->name, ...array_map(fn (float $v): float => round($v, 2), $buckets), 'total' => round(array_sum($buckets), 2)];
            })->filter(fn (array $row): bool => $row['total'] > 0)->values()->all();

        $totals = $this->sum($rows, ['current', 'late_30', 'late_60', 'late_over', 'total']);

        return [
            'description' => 'What charge customers owe, by how late it is.',
            'columns' => [
                $this->col('customer', 'Customer', 'text'), $this->col('current', 'Not yet due', 'money'), $this->col('late_30', '1–30 days late', 'money'),
                $this->col('late_60', '31–60 days late', 'money'), $this->col('late_over', 'Over 60 days', 'money'), $this->col('total', 'Total', 'money', true),
            ],
            'rows' => $rows,
            'totals' => ['customer' => 'Total', ...$totals],
            'kpis' => [
                $this->kpi('Total owed', $totals['total'], 'money', 'i-lucide-wallet'),
                $this->kpi('Late', round($totals['late_30'] + $totals['late_60'] + $totals['late_over'], 2), 'money', 'i-lucide-calendar-clock', 'warning'),
                $this->kpi('Accounts late', count(array_filter($rows, fn (array $row): bool => $row['total'] - $row['current'] > 0)).' of '.count($rows), 'text', 'i-lucide-users'),
            ],
            'note' => 'Days late count from the invoice due date (charge date + terms).'.(count($storeIds) < Store::query()->count() ? ' Only invoices of this store: a customer may owe other stores too.' : ''),
        ];
    }

    /**
     * @param  list<int>  $storeIds
     * @return array<string, mixed>
     */
    private function purchases(CarbonImmutable $from, CarbonImmutable $to, array $storeIds): array
    {
        $receipts = GoodsReceipt::query()->inStores($storeIds)->whereBetween('created_at', [$from->startOfDay(), $to->endOfDay()])->get()->groupBy('supplier_id');
        $open = PurchaseOrderLine::query()->with('purchaseOrder')
            ->whereHas('purchaseOrder', fn ($query) => $query->whereIn('store_id', $storeIds)->whereIn('status', [PurchaseOrderStatus::ORDERED, PurchaseOrderStatus::PARTIALLY_RECEIVED]))
            ->get()->groupBy(fn (PurchaseOrderLine $line): int => $line->purchaseOrder->supplier_id);

        $rows = Supplier::query()->orderBy('name')->get()->map(fn (Supplier $supplier): array => [
            'supplier' => $supplier->name,
            'receipts' => $receipts->get($supplier->id)?->count() ?? 0,
            'value' => round((float) ($receipts->get($supplier->id)?->sum('total_value') ?? 0), 2),
            'damaged' => round((float) ($receipts->get($supplier->id)?->sum('damaged_value') ?? 0), 2),
            'on_order' => round((float) ($open->get($supplier->id)?->sum(fn (PurchaseOrderLine $line): float => $line->outstandingQty() * (float) $line->unit_cost) ?? 0), 2),
        ])->filter(fn (array $row): bool => $row['receipts'] > 0 || $row['on_order'] > 0)->values()->all();

        $totals = $this->sum($rows, ['receipts', 'value', 'damaged', 'on_order']);

        return [
            'description' => 'Posted goods receipts at receipt cost including freight, and what is still on order.',
            'columns' => [
                $this->col('supplier', 'Supplier', 'text'), $this->col('receipts', 'Receipts', 'int'), $this->col('value', 'Value received', 'money', true),
                $this->col('damaged', 'Damaged', 'money'), $this->col('on_order', 'Still on order', 'money'),
            ],
            'rows' => $rows,
            'totals' => ['supplier' => 'Total', ...$totals],
            'kpis' => [
                $this->kpi('Value received', $totals['value'], 'money', 'i-lucide-banknote'),
                $this->kpi('Receipts posted', $totals['receipts'], 'int', 'i-lucide-package-check'),
                $this->kpi('Still on order', $totals['on_order'], 'money', 'i-lucide-truck'),
            ],
            'note' => 'Supplier invoices and payments are tracked from v1.1.',
        ];
    }

    /**
     * @param  list<int>  $storeIds
     * @return array<string, mixed>
     */
    private function byStore(CarbonImmutable $from, CarbonImmutable $to, array $storeIds): array
    {
        $rows = array_map(fn (array $row): array => [
            ...$row,
            'margin' => $row['net'] > 0 ? round($row['profit'] / $row['net'] * 100, 1) : null,
            'average' => $row['sales'] > 0 ? round($row['net'] / $row['sales'], 2) : 0.0,
        ], $this->storeFigures($from, $to, $storeIds));

        $totals = $this->sum($rows, ['sales', 'net', 'profit', 'stock_value']);
        $totals['margin'] = $totals['net'] > 0 ? round($totals['profit'] / $totals['net'] * 100, 1) : null;
        $totals['average'] = $totals['sales'] > 0 ? round($totals['net'] / $totals['sales'], 2) : 0.0;
        $best = array_column($rows, 'store', 'net');
        krsort($best);

        return [
            'description' => 'What each store sold and earned, excluding VAT and net of returns, and the stock it holds now.',
            'columns' => [
                $this->col('store', 'Store', 'text'), $this->col('sales', 'Sales', 'int'), $this->col('net', 'Net sales', 'money', true),
                $this->col('profit', 'Gross profit', 'money'), $this->col('margin', 'Margin', 'pct'), $this->col('average', 'Average sale', 'money'),
                $this->col('stock_value', 'Stock value now', 'money'),
            ],
            'rows' => $rows,
            'totals' => ['store' => 'Total', ...$totals],
            'kpis' => [
                $this->kpi('Net sales', $totals['net'], 'money', 'i-lucide-receipt-text'),
                $this->kpi('Gross profit', $totals['profit'], 'money', 'i-lucide-trending-up', 'success'),
                $this->kpi('Best store', $totals['net'] > 0 ? (string) reset($best) : '—', 'text', 'i-lucide-trophy'),
            ],
            'note' => 'Cost is one moving average for the whole company.',
        ];
    }

    /**
     * Sales of a period and stock value now, one row per store. The dashboard shows the same figures.
     *
     * @param  list<int>  $storeIds
     * @return list<array{store_id: int, store: string, sales: int, net: float, profit: float, stock_value: float}>
     */
    public function storeFigures(CarbonImmutable $from, CarbonImmutable $to, array $storeIds): array
    {
        $lines = $this->figures->lines($from, $to, $storeIds)->groupBy('store_id');
        $values = ProductStock::query()->inStores($storeIds)
            ->join('products', 'products.id', '=', 'product_stocks.product_id')
            ->where('products.is_active', true)
            ->where('qty_on_hand', '>', 0)
            ->groupBy('store_id')
            ->selectRaw('store_id, SUM(qty_on_hand * COALESCE(products.average_cost, 0)) as total')
            ->toBase()
            ->pluck('total', 'store_id');

        return array_values(Store::query()->whereIn('id', $storeIds)->orderBy('id')->get()->map(function (Store $store) use ($lines, $values): array {
            $mine = $lines->get($store->id) ?? collect();
            $net = round((float) $mine->sum('net'), 2);

            return [
                'store_id' => $store->id,
                'store' => $store->name,
                'sales' => $mine->pluck('sale_id')->unique()->count(),
                'net' => $net,
                'profit' => round($net - (float) $mine->sum('cost'), 2),
                'stock_value' => round((float) ($values[$store->id] ?? 0), 2),
            ];
        })->all());
    }

    /**
     * @param  list<int>  $storeIds
     * @return array<string, mixed>
     */
    private function transfers(CarbonImmutable $from, CarbonImmutable $to, array $storeIds, bool $seesCost): array
    {
        $transfers = StockTransfer::query()
            ->with(['fromStore', 'toStore', 'lines.product'])
            ->betweenStores($storeIds)
            ->where('status', '!=', TransferStatus::CANCELLED)
            ->whereBetween('created_at', [$from->startOfDay(), $to->endOfDay()])
            ->latest('id')
            ->get();

        $rows = $transfers->flatMap(fn (StockTransfer $transfer) => $transfer->lines->map(function (StockTransferLine $line) use ($transfer, $seesCost): array {
            $missing = $transfer->isInTransit() ? null : $line->missingQty();

            return [
                'number' => $transfer->number,
                'sent' => $transfer->created_at?->format('M j'),
                'stores' => "{$transfer->fromStore->name} to {$transfer->toStore->name}",
                'product' => $line->product->name,
                'unit' => $line->product->unit,
                'qty_sent' => (float) $line->qty_sent,
                'qty_received' => $transfer->isInTransit() ? null : (float) $line->qty_received,
                'qty_damaged' => $transfer->isInTransit() ? null : (float) $line->qty_damaged,
                'qty_missing' => $missing,
                ...($seesCost ? ['missing_value' => $missing === null ? null : round($missing * (float) ($line->unit_cost ?? 0), 2)] : []),
                'tone' => $missing > 0 ? 'error' : null,
            ];
        }))->values()->all();
        $missingValue = round((float) array_sum(array_column($rows, 'missing_value')), 2);

        return [
            'description' => 'Stock sent between stores and what arrived. Blank received means still on the way.',
            'columns' => [
                $this->col('number', 'Transfer', 'text'), $this->col('sent', 'Date', 'text'), $this->col('stores', 'Stores', 'text'),
                $this->col('product', 'Product', 'text', true), $this->col('qty_sent', 'Sent', 'qty'), $this->col('qty_received', 'Received', 'qty'),
                $this->col('qty_damaged', 'Damaged', 'qty'), $this->col('qty_missing', 'Missing', 'qty'),
                ...($seesCost ? [$this->col('missing_value', 'Missing value', 'money', true)] : []),
            ],
            'rows' => $rows,
            'totals' => $seesCost ? ['number' => 'Total', 'missing_value' => $missingValue] : null,
            'kpis' => [
                $this->kpi('Transfers', $transfers->count(), 'int', 'i-lucide-arrow-left-right'),
                $this->kpi('On the way', $transfers->filter(fn (StockTransfer $transfer): bool => $transfer->isInTransit())->count(), 'int', 'i-lucide-truck'),
                ...($seesCost ? [$this->kpi('Missing value', $missingValue, 'money', 'i-lucide-package-x', $missingValue > 0 ? 'error' : 'success')] : []),
            ],
            'note' => 'Cancelled transfers are left out.'.($seesCost ? ' Missing value is at the average cost when sent.' : ''),
        ];
    }

    /**
     * @param  list<int>  $storeIds
     * @return list<array{key: string, label: string, type: string, align: string, strong: bool}>
     */
    private function storeColumn(array $storeIds): array
    {
        return count($storeIds) > 1 ? [$this->col('store', 'Store', 'text')] : [];
    }

    /**
     * @return array{key: string, label: string, type: string, align: string, strong: bool}
     */
    private function col(string $key, string $label, string $type, bool $strong = false): array
    {
        return ['key' => $key, 'label' => $label, 'type' => $type, 'align' => $type === 'text' ? 'left' : 'right', 'strong' => $strong];
    }

    /**
     * @return array{label: string, value: float|int|string|null, type: string, icon: string, tone: string}
     */
    private function kpi(string $label, float|int|string|null $value, string $type, string $icon, string $tone = 'default'): array
    {
        return ['label' => $label, 'value' => $value, 'type' => $type, 'icon' => $icon, 'tone' => $tone];
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @param  list<string>  $keys
     * @return array<string, float>
     */
    private function sum(array $rows, array $keys): array
    {
        $totals = [];

        foreach ($keys as $key) {
            $totals[$key] = round((float) array_sum(array_column($rows, $key)), 2);
        }

        return $totals;
    }

    /**
     * Render a built report as CSV text (UTF-8 with BOM so spreadsheet apps read ₱ correctly).
     *
     * @param  array<string, mixed>  $report
     */
    public function toCsv(array $report): string
    {
        /** @var list<array{key: string, label: string}> $columns */
        $columns = $report['columns'];
        /** @var list<array<string, mixed>> $rows */
        $rows = $report['rows'];
        $csv = (new CsvWriter)->row(array_column($columns, 'label'));

        foreach ([...$rows, ...($report['totals'] ? [$report['totals']] : [])] as $row) {
            $csv->row(array_map(fn (array $column): mixed => $row[$column['key']] ?? '', $columns));
        }

        return "\xEF\xBB\xBF".$csv->contents();
    }
}
