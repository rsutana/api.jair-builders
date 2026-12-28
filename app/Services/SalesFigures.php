<?php

namespace App\Services;

use App\Models\Lookups\SaleStatus;
use App\Models\SaleLine;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Net sales and cost of goods sold, net of returns and excluding VAT, from posted sale lines.
 * One place so the dashboard and the reports always agree.
 */
class SalesFigures
{
    /**
     * @param  list<int>  $storeIds
     * @return Collection<int, array{sale_id: int, store_id: int, date: string, product_id: int, category_id: int, name: string, qty: float, net: float, cost: float}>
     */
    public function lines(CarbonImmutable $from, CarbonImmutable $to, array $storeIds): Collection
    {
        return SaleLine::query()
            ->with(['sale', 'product'])
            ->whereHas('sale', fn ($query) => $query
                ->whereIn('store_id', $storeIds)
                ->where('status', SaleStatus::COMPLETED)
                ->whereBetween('created_at', [$from->startOfDay(), $to->endOfDay()]))
            ->get()
            ->map(function (SaleLine $line): array {
                $sale = $line->sale;
                $base = (float) $sale->subtotal - (float) $sale->discount_total;
                $factor = $base > 0 ? ((float) $sale->total - (float) $sale->vat_total) / $base : 1.0;
                $qty = (float) $line->qty;
                $kept = $qty > 0 ? max(0.0, ($qty - (float) $line->qty_returned) / $qty) : 0.0;

                return [
                    'sale_id' => $sale->id,
                    'store_id' => $sale->store_id,
                    'date' => $sale->created_at?->toDateString() ?? '',
                    'product_id' => $line->product_id,
                    'category_id' => $line->product->category_id,
                    'name' => $line->product->name,
                    'qty' => round($qty * $kept, 3),
                    'net' => round((float) $line->line_total * $kept * $factor, 2),
                    'cost' => round((float) ($line->unit_cost ?? 0) * $qty * $kept, 2),
                ];
            });
    }

    /**
     * @param  list<int>  $storeIds
     * @return array{net: float, cost: float, profit: float, margin: float|null, count: int}
     */
    public function totals(CarbonImmutable $from, CarbonImmutable $to, array $storeIds): array
    {
        $lines = $this->lines($from, $to, $storeIds);
        $net = round((float) $lines->sum('net'), 2);
        $cost = round((float) $lines->sum('cost'), 2);

        return [
            'net' => $net,
            'cost' => $cost,
            'profit' => round($net - $cost, 2),
            'margin' => $net > 0 ? round(($net - $cost) / $net * 100, 1) : null,
            'count' => $lines->pluck('sale_id')->unique()->count(),
        ];
    }
}
