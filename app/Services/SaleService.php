<?php

namespace App\Services;

use App\Data\QuoteLine;
use App\Data\RequiredAuthorization;
use App\Exceptions\BusinessRuleException;
use App\Models\Customer;
use App\Models\Lookups\AuthorizationAction;
use App\Models\Lookups\DocumentType;
use App\Models\Lookups\PaymentMethod;
use App\Models\Lookups\SaleStatus;
use App\Models\Lookups\StockBucket;
use App\Models\Lookups\StockMovementType;
use App\Models\Sale;
use App\Models\Store;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

class SaleService
{
    public function __construct(
        private PricingService $pricing,
        private DocumentNumberService $numbers,
        private StockService $stock,
        private OwnerAuthorizationService $authorizations,
        private CustomerAccountService $accounts,
    ) {}

    /**
     * Post a sale. The cashier replaying the same Idempotency-Key gets the sale already posted.
     *
     * @param  array{customer_id: int, lines: list<array{product_id: int, qty: float|int|string, discount_pct?: float|int|string|null}>, payment_method: string, amount_received?: float|int|string|null, payment_reference?: string|null, authorization_ids?: list<int>, override_reason?: string|null}  $data
     */
    public function complete(User $cashier, Store $store, array $data, ?string $idempotencyKey = null): Sale
    {
        if ($posted = $this->alreadyPosted($cashier, $idempotencyKey)) {
            return $posted;
        }

        try {
            return $this->post($cashier, $store, $data, $idempotencyKey);
        } catch (UniqueConstraintViolationException $exception) {
            // The same sale, sent twice at the same moment: the other one was first.
            return $this->alreadyPosted($cashier, $idempotencyKey) ?? throw $exception;
        }
    }

    private function alreadyPosted(User $cashier, ?string $idempotencyKey): ?Sale
    {
        $sale = $idempotencyKey === null ? null : Sale::query()->where('idempotency_key', $idempotencyKey)->first();

        if ($sale !== null && $sale->cashier_id !== $cashier->id) {
            throw new BusinessRuleException('This sale can’t be posted again. Start a new one.', status: 409);
        }

        return $sale;
    }

    /**
     * @param  array{customer_id: int, lines: list<array{product_id: int, qty: float|int|string, discount_pct?: float|int|string|null}>, payment_method: string, amount_received?: float|int|string|null, payment_reference?: string|null, authorization_ids?: list<int>, override_reason?: string|null}  $data
     */
    private function post(User $cashier, Store $store, array $data, ?string $idempotencyKey): Sale
    {
        return DB::transaction(function () use ($cashier, $store, $data, $idempotencyKey): Sale {
            // Locked first of all for a charge sale: two counters must not both use the credit that is left.
            $customer = Customer::query()
                ->when(PaymentMethod::option($data['payment_method'])->isCharge(), fn (Builder $query) => $query->lockForUpdate())
                ->findOrFail($data['customer_id']);
            $quote = $this->pricing->quote($cashier, $store, $customer, $data['lines'], lockProducts: true);

            if ($quote->blocked !== []) {
                throw new BusinessRuleException(implode(' ', $quote->blocked), ['lines' => $quote->blocked]);
            }

            $method = $data['payment_method'];
            $payment = $this->payment($method, $customer, $quote->total, $data);
            $costTotal = round(array_sum(array_map(fn (QuoteLine $line): float => $line->qty * (float) ($line->product->average_cost ?? 0), $quote->lines)), 2);

            $sale = Sale::query()->create([
                'number' => $this->numbers->next(DocumentType::INVOICE, $store),
                'store_id' => $store->id,
                'customer_id' => $customer->id,
                'cashier_id' => $cashier->id,
                'status' => SaleStatus::COMPLETED,
                'subtotal' => $quote->subtotal,
                'discount_total' => $quote->discountTotal,
                'vat_total' => $quote->vatTotal,
                'total' => $quote->total,
                'cost_total' => $costTotal,
                'payment_method' => $method,
                'idempotency_key' => $idempotencyKey,
                ...$payment,
            ]);

            foreach ($quote->lines as $line) {
                $sale->lines()->create([
                    'product_id' => $line->product->id,
                    'qty' => $line->qty,
                    'regular_price' => $line->regularPrice,
                    'unit_price' => $line->unitPrice,
                    'discount_pct' => $line->discountPct,
                    'discount_amount' => $line->discountAmount,
                    'line_total' => $line->lineTotal,
                    'unit_cost' => $line->product->average_cost,
                    'is_over_stock' => $line->isOverStock,
                    'is_below_min_price' => $line->isBelowMinPrice,
                ]);

                $this->stock->move(
                    $line->product, $store, StockMovementType::SALE, StockBucket::SELLABLE, -$line->qty, $cashier,
                    $sale, $sale->number, $line->isOverStock ? 'Over stock · Owner authorized' : null,
                    allowNegative: $line->isOverStock,
                );
            }

            $this->authorizations->consume($cashier, $store, $quote->required, $data['authorization_ids'] ?? [], $sale, $data['override_reason'] ?? null);

            return $sale;
        });
    }

    /**
     * What the payment method's behavior requires: cash received, a reference number, or credit.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function payment(string $method, Customer $customer, float $total, array $data): array
    {
        $option = PaymentMethod::option($method);

        if (! $option->is_active || ! $option->is_pos) {
            throw new BusinessRuleException("{$option->name} can’t be used at the counter.", ['payment_method' => ['Not available at the POS.']]);
        }

        if ($option->isCharge()) {
            return $this->charge($customer, $total);
        }

        if ($option->isCash()) {
            $received = round((float) ($data['amount_received'] ?? 0), 2);

            if ($received + 0.001 < $total) {
                throw new BusinessRuleException('Cash received is short of the total.', ['amount_received' => ['Still short ₱'.number_format($total - $received, 2).'.']]);
            }

            return ['amount_received' => $received, 'change_due' => round($received - $total, 2), 'balance_due' => 0];
        }

        $reference = (string) preg_replace('/\D/', '', (string) ($data['payment_reference'] ?? ''));
        $label = $option->reference_label ?? 'reference number';

        if (strlen($reference) < max(1, $option->min_reference_length)) {
            throw new BusinessRuleException(
                "Enter the {$option->name} ".strtolower($label).' (at least '.max(1, $option->min_reference_length).' digits).',
                ['payment_reference' => ['At least '.max(1, $option->min_reference_length).' digits.']],
            );
        }

        return ['payment_reference' => $reference, 'balance_due' => 0];
    }

    /**
     * @return array<string, mixed>
     */
    private function charge(Customer $customer, float $total): array
    {
        if ($customer->is_system || ! $customer->hasCredit()) {
            throw new BusinessRuleException('Pick a customer with a charge account to charge this sale.', ['payment_method' => ['This customer has no credit limit.']]);
        }

        $available = $this->accounts->availableCredit($customer, lock: true);

        if ($available + 0.001 < $total) {
            throw new BusinessRuleException(
                "{$customer->name} can charge only ₱".number_format($available, 2).' more.',
                ['payment_method' => ['Not enough credit.']],
            );
        }

        return ['balance_due' => $total, 'due_date' => today()->addDays($customer->terms_days)];
    }

    /**
     * What voiding this sale needs from the Owner, or why it can't be voided at all.
     *
     * @return list<RequiredAuthorization>
     */
    public function voidRequirements(User $user, Sale $sale): array
    {
        if ($sale->isVoided()) {
            throw new BusinessRuleException('This sale is already voided.');
        }

        if ($sale->returns()->exists()) {
            throw new BusinessRuleException('This sale has returns. Return the remaining items instead of voiding.');
        }

        if (PaymentMethod::option($sale->payment_method)->isCharge() && (float) $sale->balance_due + 0.001 < (float) $sale->total) {
            throw new BusinessRuleException('Payments were applied to this charge sale. Return the items instead of voiding.');
        }

        if (! $user->hasPermission('void-past-sales') && ! $sale->created_at?->isToday()) {
            throw new BusinessRuleException('Clerks can void same-day sales only. Ask the Owner.', status: 403);
        }

        if (! AuthorizationAction::requiresPin(AuthorizationAction::VOID)) {
            return [];
        }

        return [new RequiredAuthorization(AuthorizationAction::VOID, "Void {$sale->number} (₱".number_format((float) $sale->total, 2).').', saleId: $sale->id, amount: (float) $sale->total)];
    }

    /**
     * @param  list<int>  $authorizationIds
     */
    public function void(User $user, Sale $sale, string $reason, array $authorizationIds = []): Sale
    {
        return DB::transaction(function () use ($user, $sale, $reason, $authorizationIds): Sale {
            $sale = Sale::query()->lockForUpdate()->with(['lines.product', 'store'])->findOrFail($sale->id);
            $store = $sale->store;
            $required = $this->voidRequirements($user, $sale);
            $this->authorizations->consume($user, $store, $required, $authorizationIds, $sale, $reason);

            $number = $this->numbers->next(DocumentType::VOID, $store);

            foreach ($sale->lines as $line) {
                $this->stock->move($line->product, $store, StockMovementType::SALE_VOID, StockBucket::SELLABLE, (float) $line->qty, $user, $sale, $number, "Void of {$sale->number}");
            }

            $sale->update([
                'status' => SaleStatus::VOIDED,
                'void_number' => $number,
                'voided_at' => now(),
                'voided_by' => $user->id,
                'void_reason' => $reason,
                'balance_due' => 0,
            ]);

            return $sale;
        });
    }
}
