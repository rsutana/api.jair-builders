<?php

namespace App\Services;

use App\Enums\SaleStatus;
use App\Models\Customer;
use App\Models\Sale;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Charge-account figures: what a customer owes, what is late and how much more they may charge.
 */
class CustomerAccountService
{
    /**
     * @return Builder<Sale>
     */
    public function openInvoices(Customer $customer): Builder
    {
        return Sale::query()
            ->where('customer_id', $customer->id)
            ->where('status', SaleStatus::Completed)
            ->where('balance_due', '>', 0);
    }

    public function balance(Customer $customer): float
    {
        return round((float) $this->openInvoices($customer)->sum('balance_due'), 2);
    }

    public function overdue(Customer $customer): float
    {
        return round((float) $this->openInvoices($customer)->whereDate('due_date', '<', today())->sum('balance_due'), 2);
    }

    public function availableCredit(Customer $customer): float
    {
        return round(max(0, (float) $customer->credit_limit - $this->balance($customer)), 2);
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
        $balances = Sale::query()->whereIn('customer_id', $ids)->where('status', SaleStatus::Completed)
            ->groupBy('customer_id')->selectRaw('customer_id, SUM(balance_due) as total')->pluck('total', 'customer_id');
        $overdue = Sale::query()->whereIn('customer_id', $ids)->where('status', SaleStatus::Completed)->where('balance_due', '>', 0)
            ->whereDate('due_date', '<', today())
            ->groupBy('customer_id')->selectRaw('customer_id, SUM(balance_due) as total')->pluck('total', 'customer_id');

        $result = [];

        foreach ($ids as $id) {
            $result[$id] = ['balance' => round((float) ($balances[$id] ?? 0), 2), 'overdue' => round((float) ($overdue[$id] ?? 0), 2)];
        }

        return $result;
    }
}
