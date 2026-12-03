<?php

namespace App\Services;

use App\Data\QuoteLine;
use App\Data\RequiredAuthorization;
use App\Enums\AuthorizationAction;
use App\Enums\DocumentType;
use App\Enums\PaymentMethod;
use App\Enums\SaleStatus;
use App\Enums\StockBucket;
use App\Enums\StockMovementType;
use App\Exceptions\BusinessRuleException;
use App\Models\Customer;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class SaleService
{
    public function __construct(
        private PricingService $pricing,
        private DocumentNumberService $numbers,
        private StockService $stock,
        private OwnerAuthorizationService $authorizations,
        private CustomerAccountService $accounts,
        private SettingsService $settings,
    ) {}

    /**
     * Post a sale. Replaying the same Idempotency-Key returns the sale already posted.
     *
     * @param  array{customer_id: int, lines: list<array{product_id: int, qty: float|int|string, discount_pct?: float|int|string|null}>, payment_method: string, amount_received?: float|int|string|null, payment_reference?: string|null, authorization_ids?: list<int>, override_reason?: string|null}  $data
     */
    public function complete(User $cashier, array $data, ?string $idempotencyKey = null): Sale
    {
        if ($idempotencyKey !== null && ($existing = Sale::query()->where('idempotency_key', $idempotencyKey)->first())) {
            return $existing;
        }

        return DB::transaction(function () use ($cashier, $data, $idempotencyKey): Sale {
            $customer = Customer::query()->findOrFail($data['customer_id']);
            $quote = $this->pricing->quote($cashier, $customer, $data['lines'], lockProducts: true);

            if ($quote->blocked !== []) {
                throw new BusinessRuleException(implode(' ', $quote->blocked), ['lines' => $quote->blocked]);
            }

            $method = PaymentMethod::from($data['payment_method']);
            $payment = $this->payment($method, $customer, $quote->total, $data);
            $costTotal = round(array_sum(array_map(fn (QuoteLine $line): float => $line->qty * (float) ($line->product->average_cost ?? 0), $quote->lines)), 2);

            $sale = Sale::query()->create([
                'number' => $this->numbers->next(DocumentType::Invoice),
                'customer_id' => $customer->id,
                'cashier_id' => $cashier->id,
                'status' => SaleStatus::Completed,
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
                    $line->product, StockMovementType::Sale, StockBucket::Sellable, -$line->qty, $cashier,
                    $sale, $sale->number, $line->isOverStock ? 'Over stock · Owner authorized' : null,
                    allowNegative: $line->isOverStock,
                );
            }

            $this->authorizations->consume($cashier, $quote->required, $data['authorization_ids'] ?? [], $sale, $data['override_reason'] ?? null);

            return $sale;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function payment(PaymentMethod $method, Customer $customer, float $total, array $data): array
    {
        $reference = preg_replace('/\D/', '', (string) ($data['payment_reference'] ?? ''));

        return match ($method) {
            PaymentMethod::Cash => (function () use ($data, $total): array {
                $received = round((float) ($data['amount_received'] ?? 0), 2);

                if ($received + 0.001 < $total) {
                    throw new BusinessRuleException('Cash received is short of the total.', ['amount_received' => ['Still short ₱'.number_format($total - $received, 2).'.']]);
                }

                return ['amount_received' => $received, 'change_due' => round($received - $total, 2), 'balance_due' => 0];
            })(),
            PaymentMethod::Ewallet => strlen((string) $reference) >= 6
                ? ['payment_reference' => $reference, 'balance_due' => 0]
                : throw new BusinessRuleException('Enter the GCash or Maya reference number (at least 6 digits).', ['payment_reference' => ['At least 6 digits.']]),
            PaymentMethod::Card => strlen((string) $reference) >= 4
                ? ['payment_reference' => $reference, 'balance_due' => 0]
                : throw new BusinessRuleException('Enter the card approval code (at least 4 digits).', ['payment_reference' => ['At least 4 digits.']]),
            PaymentMethod::Account => $this->charge($customer, $total),
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function charge(Customer $customer, float $total): array
    {
        if ($customer->is_system || ! $customer->hasCredit()) {
            throw new BusinessRuleException('Pick a customer with a charge account to charge this sale.', ['payment_method' => ['This customer has no credit limit.']]);
        }

        $available = $this->accounts->availableCredit($customer);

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

        if ($sale->payment_method === PaymentMethod::Account && (float) $sale->balance_due + 0.001 < (float) $sale->total) {
            throw new BusinessRuleException('Payments were applied to this charge sale. Return the items instead of voiding.');
        }

        if ($user->isClerk() && ! $sale->created_at?->isToday()) {
            throw new BusinessRuleException('Clerks can void same-day sales only. Ask the Owner.', status: 403);
        }

        if (! $this->settings->isPinRequired(AuthorizationAction::Void)) {
            return [];
        }

        return [new RequiredAuthorization(AuthorizationAction::Void, "Void {$sale->number} (₱".number_format((float) $sale->total, 2).').', saleId: $sale->id, amount: (float) $sale->total)];
    }

    /**
     * @param  list<int>  $authorizationIds
     */
    public function void(User $user, Sale $sale, string $reason, array $authorizationIds = []): Sale
    {
        return DB::transaction(function () use ($user, $sale, $reason, $authorizationIds): Sale {
            $sale = Sale::query()->lockForUpdate()->with('lines.product')->findOrFail($sale->id);
            $required = $this->voidRequirements($user, $sale);
            $this->authorizations->consume($user, $required, $authorizationIds, $sale, $reason);

            $number = $this->numbers->next(DocumentType::Void);

            foreach ($sale->lines as $line) {
                $this->stock->move($line->product, StockMovementType::SaleVoid, StockBucket::Sellable, (float) $line->qty, $user, $sale, $number, "Void of {$sale->number}");
            }

            $sale->update([
                'status' => SaleStatus::Voided,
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
