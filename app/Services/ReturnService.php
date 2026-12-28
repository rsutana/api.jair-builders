<?php

namespace App\Services;

use App\Data\RequiredAuthorization;
use App\Exceptions\BusinessRuleException;
use App\Models\Lookups\AuthorizationAction;
use App\Models\Lookups\DocumentType;
use App\Models\Lookups\PaymentMethod;
use App\Models\Lookups\RefundMethod;
use App\Models\Lookups\StockBucket;
use App\Models\Lookups\StockMovementType;
use App\Models\Sale;
use App\Models\SaleLine;
use App\Models\SaleReturn;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ReturnService
{
    public function __construct(
        private DocumentNumberService $numbers,
        private StockService $stock,
        private OwnerAuthorizationService $authorizations,
        private SettingsService $settings,
    ) {}

    /**
     * Returns stay in the store of the sale. Price each returned unit at what the customer actually paid (after discount, incl. VAT).
     *
     * @param  list<array{sale_line_id: int, qty_good?: float|int|string|null, qty_damaged?: float|int|string|null}>  $lines
     * @return array{lines: list<array{line: SaleLine, good: float, damaged: float, amount: float}>, total: float, items: float}
     */
    public function price(Sale $sale, array $lines): array
    {
        if ($sale->isVoided()) {
            throw new BusinessRuleException('This sale was voided; there is nothing to return.');
        }

        $saleLines = $sale->lines()->with('product')->get()->keyBy('id');
        $net = (float) $saleLines->sum('line_total');
        $factor = $net > 0 ? (float) $sale->total / $net : 1.0;
        $priced = [];

        foreach ($lines as $index => $input) {
            $line = $saleLines->get((int) $input['sale_line_id']);
            $good = round((float) ($input['qty_good'] ?? 0), 3);
            $damaged = round((float) ($input['qty_damaged'] ?? 0), 3);

            if ($line === null) {
                throw new BusinessRuleException('That item is not on this sale.', ["lines.{$index}.sale_line_id" => ['Not on this sale.']]);
            }

            if ($good + $damaged <= 0) {
                continue;
            }

            if ($good + $damaged > $line->returnableQty() + 0.0005) {
                throw new BusinessRuleException(
                    "Only {$line->returnableQty()} {$line->product->unit} of {$line->product->name} can still be returned.",
                    ["lines.{$index}.qty_good" => ['More than was sold.']],
                );
            }

            if (! $line->product->is_decimal_qty && (floor($good) !== $good || floor($damaged) !== $damaged)) {
                throw new BusinessRuleException("{$line->product->name} is returned in whole units.", ["lines.{$index}.qty_good" => ['Whole numbers only.']]);
            }

            $unit = (float) $line->line_total / (float) $line->qty * $factor;
            $priced[] = ['line' => $line, 'good' => $good, 'damaged' => $damaged, 'amount' => round($unit * ($good + $damaged), 2)];
        }

        if ($priced === []) {
            throw new BusinessRuleException('Pick at least one item to return.', ['lines' => ['Nothing to return.']]);
        }

        return [
            'lines' => $priced,
            'total' => round(array_sum(array_column($priced, 'amount')), 2),
            'items' => array_sum(array_map(fn (array $row): float => $row['good'] + $row['damaged'], $priced)),
        ];
    }

    /**
     * @return list<RequiredAuthorization>
     */
    public function requirements(Sale $sale, float $amount): array
    {
        $required = [];

        if (AuthorizationAction::requiresPin(AuthorizationAction::REFUND)) {
            $required[] = new RequiredAuthorization(AuthorizationAction::REFUND, 'Refund ₱'.number_format($amount, 2)." from {$sale->number}.", saleId: $sale->id, thresholds: ['amount' => $amount], amount: $amount);
        }

        $window = $this->settings->current()->return_window_days;

        if ($sale->created_at !== null && $sale->created_at->copy()->startOfDay()->addDays($window)->isBefore(today()) && AuthorizationAction::requiresPin(AuthorizationAction::LATE_RETURN)) {
            $required[] = new RequiredAuthorization(AuthorizationAction::LATE_RETURN, "{$sale->number} is past the {$window}-day return window.", saleId: $sale->id);
        }

        return $required;
    }

    /**
     * @param  array{reason: string, refund_method: string, lines: list<array{sale_line_id: int, qty_good?: float|int|string|null, qty_damaged?: float|int|string|null}>, authorization_ids?: list<int>}  $data
     */
    public function create(User $user, Sale $sale, array $data): SaleReturn
    {
        return DB::transaction(function () use ($user, $sale, $data): SaleReturn {
            $sale = Sale::query()->lockForUpdate()->with('store')->findOrFail($sale->id);
            $store = $sale->store;
            $priced = $this->price($sale, $data['lines']);
            $method = $data['refund_method'];

            $refund = RefundMethod::option($method);
            $isChargeSale = PaymentMethod::option($sale->payment_method)->isCharge();

            if ($refund->behavior === RefundMethod::BEHAVIOR_CREDIT && ! $isChargeSale) {
                throw new BusinessRuleException('Credit to account is only for charge sales.', ['refund_method' => ['Pick cash or original method.']]);
            }

            $return = SaleReturn::query()->create([
                'number' => $this->numbers->next(DocumentType::SALE_RETURN, $store),
                'sale_id' => $sale->id,
                'user_id' => $user->id,
                'reason' => $data['reason'],
                'refund_method' => $method,
                'refund_total' => $priced['total'],
            ]);

            $this->authorizations->consume($user, $store, $this->requirements($sale, $priced['total']), $data['authorization_ids'] ?? [], $return, $data['reason']);

            foreach ($priced['lines'] as $row) {
                $line = $row['line'];
                $return->lines()->create([
                    'sale_line_id' => $line->id,
                    'product_id' => $line->product_id,
                    'qty_good' => $row['good'],
                    'qty_damaged' => $row['damaged'],
                    'amount' => $row['amount'],
                ]);
                $line->increment('qty_returned', $row['good'] + $row['damaged']);

                if ($row['good'] > 0) {
                    $this->stock->move($line->product, $store, StockMovementType::RETURN_GOOD, StockBucket::SELLABLE, $row['good'], $user, $return, $return->number, $data['reason']);
                }

                if ($row['damaged'] > 0) {
                    $this->stock->move($line->product, $store, StockMovementType::RETURN_DAMAGED, StockBucket::DAMAGED, $row['damaged'], $user, $return, $return->number, $data['reason']);
                }
            }

            $creditToAccount = $isChargeSale && $refund->behavior !== RefundMethod::BEHAVIOR_CASH;

            $sale->update([
                'returned_total' => round((float) $sale->returned_total + $priced['total'], 2),
                'balance_due' => $creditToAccount ? max(0, round((float) $sale->balance_due - $priced['total'], 2)) : $sale->balance_due,
            ]);

            return $return;
        });
    }
}
