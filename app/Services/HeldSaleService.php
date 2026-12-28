<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\HeldSale;
use App\Models\Lookups\DocumentType;
use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Parked carts. Their quantities are reserved (not available to other sales) until resumed,
 * discarded or released at the end of the day.
 */
class HeldSaleService
{
    public function __construct(
        private DocumentNumberService $numbers,
        private StockService $stock,
        private PricingService $pricing,
    ) {}

    /**
     * @param  list<array{product_id: int, qty: float|int|string, discount_pct?: float|int|string|null}>  $lines
     */
    public function hold(User $user, Store $store, Customer $customer, array $lines): HeldSale
    {
        $this->pricing->quote($user, $store, $customer, $lines);

        return DB::transaction(function () use ($user, $store, $customer, $lines): HeldSale {
            $held = HeldSale::query()->create([
                'number' => $this->numbers->next(DocumentType::HELD_SALE, $store),
                'store_id' => $store->id,
                'customer_id' => $customer->id,
                'user_id' => $user->id,
            ]);

            foreach ($lines as $line) {
                $held->lines()->create([
                    'product_id' => (int) $line['product_id'],
                    'qty' => (float) $line['qty'],
                    'discount_pct' => (float) ($line['discount_pct'] ?? 0),
                ]);
                $this->stock->reserve(Product::query()->findOrFail((int) $line['product_id']), $store, (float) $line['qty']);
            }

            return $held;
        });
    }

    public function release(HeldSale $held): HeldSale
    {
        return DB::transaction(function () use ($held): HeldSale {
            $held = HeldSale::query()->lockForUpdate()->with(['lines.product', 'store'])->findOrFail($held->id);

            if ($held->released_at !== null) {
                return $held;
            }

            foreach ($held->lines as $line) {
                $this->stock->release($line->product, $held->store, (float) $line->qty);
            }

            $held->update(['released_at' => now()]);

            return $held;
        });
    }

    public function releaseAll(): int
    {
        $count = 0;

        HeldSale::query()->whereNull('released_at')->each(function (HeldSale $held) use (&$count): void {
            $this->release($held);
            $count++;
        });

        return $count;
    }
}
