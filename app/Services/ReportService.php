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
use App\Models\OwnerAuthorization;
use App\Models\Product;
use App\Models\PurchaseOrderLine;
use App\Models\Sale;
use App\Models\Supplier;
use Carbon\CarbonImmutable;

/**
 * The report library. Every report answers the same shape so the screen and the CSV export
 * render any of them: columns (with a type), rows keyed by column, totals, KPIs and a note.
 */
class ReportService
{
    /**
     * @var array<string, array{group: string, title: string, periodic: bool}>
     */
    public const LIBRARY = [
        'sales-summary' => ['group' => 'Sales', 'title' => 'Sales summary', 'periodic' => true, 'icon' => 'i-lucide-receipt-text'],
        'gross-profit' => ['group' => 'Profit', 'title' => 'Gross profit by category', 'periodic' => true, 'icon' => 'i-lucide-trending-up'],
        'inventory-valuation' => ['group' => 'Inventory', 'title' => 'Inventory valuation', 'periodic' => false, 'icon' => 'i-lucide-warehouse'],
        'reorder' => ['group' => 'Inventory', 'title' => 'Low stock and reorder', 'periodic' => false, 'icon' => 'i-lucide-package-minus'],
        'overrides' => ['group' => 'Control', 'title' => 'Overrides and voids', 'periodic' => true, 'icon' => 'i-lucide-shield-alert'],
        'receivables-aging' => ['group' => 'Customers', 'title' => 'Receivables aging', 'periodic' => false, 'icon' => 'i-lucide-calendar-clock'],
        'purchases' => ['group' => 'Purchasing', 'title' => 'Purchases by supplier', 'periodic' => true, 'icon' => 'i-lucide-truck'],
    ];

    public function __construct(
        private SalesFigures $figures,
        private PurchaseOrderService $orders,
    ) {}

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
     * @return array<string, mixed>
     */
    public function build(string $report, string $period = 'week', ?string $from = null, ?string $to = null): array
    {
        $meta = self::LIBRARY[$report] ?? throw new BusinessRuleException('Unknown report.');
        [$start, $end, $label] = $this->period($period, $from, $to);

        $body = match ($report) {
            'sales-summary' => $this->salesSummary($start, $end),
            'gross-profit' => $this->grossProfit($start, $end),
            'inventory-valuation' => $this->valuation(),
            'reorder' => $this->reorder(),
            'overrides' => $this->overrides($start, $end),
            'receivables-aging' => $this->aging(),
            'purchases' => $this->purchases($start, $end),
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
     * @return array<string, mixed>
     */
    private function salesSummary(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $byDay = $from->diffInDays($to) <= 31;
        $sales = Sale::query()->where('status', SaleStatus::COMPLETED)->whereBetween('created_at', [$from->startOfDay(), $to->endOfDay()])->get();
        $lines = $this->figures->lines($from, $to);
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
     * @return array<string, mixed>
     */
    private function grossProfit(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $lines = $this->figures->lines($from, $to);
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
     * @return array<string, mixed>
     */
    private function valuation(): array
    {
        $products = Product::query()->where('is_active', true)->where('qty_on_hand', '>', 0)->orderBy('name')->get();
        $total = (float) $products->sum(fn (Product $product): float => (float) $product->qty_on_hand * (float) ($product->average_cost ?? 0));
        $rows = $products->map(fn (Product $product): array => [
            'product' => $product->name,
            'sku' => $product->sku,
            'on_hand' => (float) $product->qty_on_hand,
            'unit' => $product->unit,
            'cost' => $product->average_cost !== null ? (float) $product->average_cost : null,
            'value' => round((float) $product->qty_on_hand * (float) ($product->average_cost ?? 0), 2),
            'share' => $total > 0 ? round((float) $product->qty_on_hand * (float) ($product->average_cost ?? 0) / $total * 100, 1) : null,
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
            ],
            'note' => 'Never valued at the latest purchase price.',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function reorder(): array
    {
        $rows = array_map(fn (array $row): array => [
            'product' => $row['product']->name,
            'available' => $row['available'],
            'unit' => $row['product']->unit,
            'reorder_at' => (float) $row['product']->reorder_level,
            'max_stock' => (float) $row['product']->max_stock,
            'on_order' => $row['on_order'],
            'suggested' => $row['suggested'],
            'supplier' => $row['product']->preferredSupplier->name ?? '—',
            'tone' => $row['available'] <= 0 ? 'error' : 'warning',
        ], $this->orders->reorderSuggestions());

        return [
            'description' => 'Products whose available quantity is below the reorder level, with a suggested order up to maximum stock.',
            'columns' => [
                $this->col('product', 'Product', 'text'), $this->col('available', 'Available', 'qty', true), $this->col('reorder_at', 'Reorder at', 'qty'),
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
            'note' => 'Suggested order = maximum stock − available − already on order.',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function overrides(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $rows = OwnerAuthorization::query()
            ->with(['requester', 'authorizer', 'usedFor'])
            ->whereNotNull('used_at')
            ->whereBetween('created_at', [$from->startOfDay(), $to->endOfDay()])
            ->latest('id')
            ->get()
            ->map(fn (OwnerAuthorization $auth): array => [
                'when' => $auth->created_at?->format('M j H:i'),
                'action' => AuthorizationAction::label($auth->action),
                'document' => $auth->usedFor?->getAttribute('number') ?? '—',
                'clerk' => $auth->requester->name,
                'authorized_by' => $auth->authorizer->name,
                'reason' => $auth->reason,
                'amount' => $auth->amount !== null ? (float) $auth->amount : null,
            ])->values()->all();

        $voids = Sale::query()->where('status', SaleStatus::VOIDED)->whereBetween('voided_at', [$from->startOfDay(), $to->endOfDay()])->count();

        return [
            'description' => 'Every action an Owner approved, with who asked, who approved and the reason.',
            'columns' => [
                $this->col('when', 'When', 'text'), $this->col('action', 'Action', 'text', true), $this->col('document', 'Document', 'text'),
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
     * @return array<string, mixed>
     */
    private function aging(): array
    {
        $today = CarbonImmutable::today();
        $rows = Customer::query()->where('credit_limit', '>', 0)->orWhereHas('sales', fn ($query) => $query->where('balance_due', '>', 0))->orderBy('name')->get()
            ->map(function (Customer $customer) use ($today): array {
                $buckets = ['current' => 0.0, 'late_30' => 0.0, 'late_60' => 0.0, 'late_over' => 0.0];
                Sale::query()->where('customer_id', $customer->id)->where('status', SaleStatus::COMPLETED)->whereIn('payment_method', PaymentMethod::chargeCodes())->where('balance_due', '>', 0)->get()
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
            'note' => 'Days late count from the invoice due date (charge date + terms).',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function purchases(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $receipts = GoodsReceipt::query()->whereBetween('created_at', [$from->startOfDay(), $to->endOfDay()])->get()->groupBy('supplier_id');
        $open = PurchaseOrderLine::query()->with('purchaseOrder')
            ->whereHas('purchaseOrder', fn ($query) => $query->whereIn('status', [PurchaseOrderStatus::ORDERED, PurchaseOrderStatus::PARTIALLY_RECEIVED]))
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
        $handle = fopen('php://temp', 'r+');

        if ($handle === false) {
            return '';
        }

        fwrite($handle, "\xEF\xBB\xBF");
        fputcsv($handle, array_column($columns, 'label'), escape: '\\');

        foreach ([...$rows, ...($report['totals'] ? [$report['totals']] : [])] as $row) {
            fputcsv($handle, array_map(fn (array $column): string => (string) ($row[$column['key']] ?? ''), $columns), escape: '\\');
        }

        rewind($handle);
        $csv = (string) stream_get_contents($handle);
        fclose($handle);

        return $csv;
    }
}
