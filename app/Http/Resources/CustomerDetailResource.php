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
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $charges = Sale::query()
            ->where('customer_id', $this->id)
            ->whereIn('payment_method', PaymentMethod::chargeCodes())
            ->where('status', 'completed')
            ->where(fn ($query) => $query->where('balance_due', '>', 0)->orWhere('created_at', '>=', now()->subDays(90)))
            ->orderBy('due_date')
            ->get();

        $payments = CustomerPayment::query()->where('customer_id', $this->id)->with('user')->latest('id')->limit(10)->get();
        $recentSales = Sale::query()->where('customer_id', $this->id)->latest('id')->limit(10)->get();

        $activity = $recentSales->map(fn (Sale $sale): array => [
            'at' => $sale->created_at?->toIso8601String(),
            'what' => $sale->number.' · '.(PaymentMethod::option($sale->payment_method)->isCharge() ? 'charged' : PaymentMethod::label($sale->payment_method)).($sale->isVoided() ? ' · voided' : ''),
            'amount' => (float) $sale->total,
        ])->concat($payments->map(fn (CustomerPayment $payment): array => [
            'at' => $payment->created_at?->toIso8601String(),
            'what' => 'Payment '.$payment->number.' · '.PaymentMethod::label($payment->method).($payment->reference ? ' '.$payment->reference : ''),
            'amount' => -(float) $payment->amount,
        ]))->sortByDesc('at')->values()->take(12)->all();

        return [
            ...parent::toArray($request),
            'invoices' => $charges->map(fn (Sale $sale): array => [
                'id' => $sale->id,
                'number' => $sale->number,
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
