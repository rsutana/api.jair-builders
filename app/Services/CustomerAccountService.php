<?php

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use App\Models\Customer;
use App\Models\CustomerPayment;
use App\Models\Lookups\DocumentType;
use App\Models\Lookups\SaleStatus;
use App\Models\Sale;
use App\Models\Store;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Charge-account figures: what a customer owes, what is late and how much more they may charge.
 * One limit and one balance for all stores.
 */
class CustomerAccountService
{
    public function __construct(
        private DocumentNumberService $numbers,
        private AuditService $audit,
    ) {}

    /**
     * @return Builder<Sale>
     */
    public function openInvoices(Customer $customer): Builder
    {
        return Sale::query()
            ->where('customer_id', $customer->id)
            ->where('status', SaleStatus::COMPLETED)
            ->where('balance_due', '>', 0);
    }

    /**
     * With `$lock` it includes invoices that other counters saved since this transaction's first query.
     */
    public function balance(Customer $customer, bool $lock = false): float
    {
        return round((float) $this->openInvoices($customer)->when($lock, fn (Builder $query) => $query->lockForUpdate())->sum('balance_due'), 2);
    }

    public function overdue(Customer $customer): float
    {
        return round((float) $this->openInvoices($customer)->whereDate('due_date', '<', today())->sum('balance_due'), 2);
    }

    public function availableCredit(Customer $customer, bool $lock = false): float
    {
        return round(max(0, (float) $customer->credit_limit - $this->balance($customer, $lock)), 2);
    }

    /**
     * @return array{balance: float, overdue: float, available: float, status: string}
     */
    public function summary(Customer $customer): array
    {
        $balance = $this->balance($customer);
        $overdue = $this->overdue($customer);
        $limit = (float) $customer->credit_limit;
        $available = round(max(0, $limit - $balance), 2);

        return [
            'balance' => $balance,
            'overdue' => $overdue,
            'available' => $available,
            'status' => $this->status($customer, $overdue, $available),
        ];
    }

    public function status(Customer $customer, float $overdue, float $available): string
    {
        $limit = (float) $customer->credit_limit;

        return match (true) {
            $customer->is_system => 'system',
            $overdue > 0 && $available < $limit * 0.1 => 'on_hold',
            $overdue > 0 => 'overdue',
            $limit > 0 => 'good_standing',
            default => 'no_credit',
        };
    }

    /**
     * Balances for many customers in two queries, keyed by customer id.
     *
     * @param  Collection<int, Customer>  $customers
     * @return array<int, array{balance: float, overdue: float}>
     */
    public function balancesFor(Collection $customers): array
    {
        $ids = $customers->pluck('id')->all();
        $balances = Sale::query()->whereIn('customer_id', $ids)->where('status', SaleStatus::COMPLETED)
            ->groupBy('customer_id')->selectRaw('customer_id, SUM(balance_due) as total')->pluck('total', 'customer_id');
        $overdue = Sale::query()->whereIn('customer_id', $ids)->where('status', SaleStatus::COMPLETED)->where('balance_due', '>', 0)
            ->whereDate('due_date', '<', today())
            ->groupBy('customer_id')->selectRaw('customer_id, SUM(balance_due) as total')->pluck('total', 'customer_id');

        $result = [];

        foreach ($ids as $id) {
            $result[$id] = ['balance' => round((float) ($balances[$id] ?? 0), 2), 'overdue' => round((float) ($overdue[$id] ?? 0), 2)];
        }

        return $result;
    }

    /**
     * Apply an amount to open charge invoices, oldest due date first. With `$lock` the balance is that of the locked invoices.
     *
     * @return list<array{sale: Sale, applied: float, remaining: float}>
     */
    public function allocate(Customer $customer, float $amount, bool $lock = false): array
    {
        $invoices = $this->openInvoices($customer)->orderBy('due_date')->orderBy('id')->when($lock, fn (Builder $query) => $query->lockForUpdate())->get();
        $balance = round((float) $invoices->sum('balance_due'), 2);

        if ($amount <= 0) {
            throw new BusinessRuleException('Enter an amount greater than 0.', ['amount' => ['Enter an amount.']]);
        }

        if ($amount > $balance + 0.001) {
            throw new BusinessRuleException("{$customer->name} owes only ₱".number_format($balance, 2).'.', ['amount' => ['Amount is too high.']]);
        }

        $left = round($amount, 2);
        $rows = [];

        foreach ($invoices as $sale) {
            $open = (float) $sale->balance_due;
            $applied = round(min($left, $open), 2);
            $left = round($left - $applied, 2);
            $rows[] = ['sale' => $sale, 'applied' => $applied, 'remaining' => round($open - $applied, 2)];
        }

        return $rows;
    }

    public function postPayment(User $user, Store $store, Customer $customer, float $amount, string $method, ?string $reference): CustomerPayment
    {
        return DB::transaction(function () use ($user, $store, $customer, $amount, $method, $reference): CustomerPayment {
            $customer = Customer::query()->lockForUpdate()->findOrFail($customer->id);
            $rows = $this->allocate($customer, $amount, lock: true);

            $payment = CustomerPayment::query()->create([
                'number' => $this->numbers->next(DocumentType::PAYMENT, $store),
                'store_id' => $store->id,
                'customer_id' => $customer->id,
                'amount' => round($amount, 2),
                'method' => $method,
                'reference' => $reference,
                'user_id' => $user->id,
            ]);

            foreach ($rows as $row) {
                if ($row['applied'] <= 0) {
                    continue;
                }
                $payment->allocations()->create(['sale_id' => $row['sale']->id, 'amount' => $row['applied']]);
                $row['sale']->update(['balance_due' => $row['remaining']]);
            }

            return $payment;
        });
    }

    public function changeCredit(User $user, Customer $customer, float $limit, int $termsDays): Customer
    {
        if ($customer->is_system) {
            throw new BusinessRuleException('The walk-in customer can’t have credit.');
        }

        return DB::transaction(function () use ($user, $customer, $limit, $termsDays): Customer {
            $customer = Customer::query()->lockForUpdate()->findOrFail($customer->id);
            $old = ['credit_limit' => (float) $customer->credit_limit, 'terms_days' => $customer->terms_days];
            $customer->update(['credit_limit' => $limit, 'terms_days' => $limit > 0 ? $termsDays : 0]);
            $this->audit->record($user, 'customer.credit', $customer, $old, ['credit_limit' => $limit, 'terms_days' => $customer->terms_days]);

            return $customer;
        });
    }
}
