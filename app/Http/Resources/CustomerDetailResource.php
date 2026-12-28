<?php

namespace App\Http\Resources;

use App\Models\Customer;
use App\Models\CustomerPayment;
use App\Models\Lookups\PaymentMethod;
use App\Models\Sale;
use Illuminate\Http\Request;

/**
 * Customer plus their charge invoices and recent activity (Owner screens).
 *
 * @mixin Customer
 */
class CustomerDetailResource extends CustomerResource
{
    /** Sales and payments together; enough to reach back into the month before. */
    private const RECENT_ACTIVITY = 30;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $charges = Sale::query()
            ->with('store')
            ->where('customer_id', $this->id)
            ->whereIn('payment_method', PaymentMethod::chargeCodes())
            ->where('status', 'completed')
            ->where(fn ($query) => $query->where('balance_due', '>', 0)->orWhere('created_at', '>=', now()->subDays(90)))
            ->orderBy('due_date')
            ->get();

        $payments = CustomerPayment::query()->where('customer_id', $this->id)->with(['user', 'store'])->latest('id')->limit(self::RECENT_ACTIVITY)->get();
        $recentSales = Sale::query()->where('customer_id', $this->id)->with('store')->latest('id')->limit(self::RECENT_ACTIVITY)->get();

        $activity = $recentSales->map(fn (Sale $sale): array => [
            'at' => $sale->created_at?->toIso8601String(),
            'number' => $sale->number,
            'store' => $sale->store->name,
            'label' => PaymentMethod::option($sale->payment_method)->isCharge() ? 'Charged to account' : PaymentMethod::label($sale->payment_method),
            'amount' => (float) $sale->total,
            'is_voided' => $sale->isVoided(),
        ])->concat($payments->map(fn (CustomerPayment $payment): array => [
            'at' => $payment->created_at?->toIso8601String(),
            'number' => $payment->number,
            'store' => $payment->store->name,
            'label' => 'Payment · '.PaymentMethod::label($payment->method).($payment->reference ? ' '.$payment->reference : ''),
            'amount' => -(float) $payment->amount,
            'is_voided' => false,
        ]))->sortByDesc('at')->values()->take(self::RECENT_ACTIVITY)->all();

        return [
            ...parent::toArray($request),
            'invoices' => $charges->map(fn (Sale $sale): array => [
                'id' => $sale->id,
                'number' => $sale->number,
                'store' => ['id' => $sale->store->id, 'name' => $sale->store->name],
                'at' => $sale->created_at?->toIso8601String(),
                'date' => $sale->created_at?->toDateString(),
                'due_date' => $sale->due_date?->toDateString(),
                'days_late' => $sale->due_date !== null && (float) $sale->balance_due > 0 ? max(0, (int) $sale->due_date->diffInDays(today(), false)) : 0,
                'total' => (float) $sale->total,
                'balance_due' => (float) $sale->balance_due,
            ])->all(),
            'activity' => $activity,
        ];
    }
}
