<?php

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use App\Models\Lookups\StockBucket;
use App\Models\Product;
use App\Models\ProductStock;
use App\Models\StockMovement;
use App\Models\Store;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * The only place stock quantities change. Every change is in one store and writes one ledger row.
 * Whoever locks products and their stock rows locks the products first.
 */
class StockService
{
    public function move(
        Product $product,
        Store $store,
        string $type,
        string $bucket,
        float $qtyChange,
        ?User $user = null,
        ?Model $reference = null,
        ?string $referenceNumber = null,
        ?string $note = null,
        ?float $unitCost = null,
        bool $allowNegative = false,
    ): StockMovement {
        return DB::transaction(function () use ($product, $store, $type, $bucket, $qtyChange, $user, $reference, $referenceNumber, $note, $unitCost, $allowNegative): StockMovement {
            if (! $store->is_active) {
                throw new BusinessRuleException("{$store->name} is closed. Reopen it to change its stock.");
            }

            $stock = $this->lock($product, $store);
            $column = StockBucket::quantityColumn($bucket);
            $isSellable = $column === 'qty_on_hand';
            $after = round((float) $stock->{$column} + $qtyChange, 3);

            if ($after < 0 && (! $isSellable || ! $allowNegative)) {
                throw new BusinessRuleException(
                    "{$product->name} would go below zero ({$this->qty($after)} {$product->unit}).",
                    ['qty' => ['Stock can’t go below 0.']],
                );
            }

            $stock->update([$column => $after, 'is_stocked' => true]);

            return StockMovement::query()->create([
                'product_id' => $product->id,
                'store_id' => $store->id,
                'type' => $type,
                'bucket' => $bucket,
                'qty_change' => $qtyChange,
                'balance_after' => $after,
                'unit_cost' => $unitCost ?? ($product->average_cost !== null ? (float) $product->average_cost : null),
                'reference_type' => $reference?->getMorphClass(),
                'reference_id' => $reference?->getKey(),
                'reference_number' => $referenceNumber,
                'user_id' => $user?->id,
                'note' => $note,
            ]);
        });
    }

    public function reserve(Product $product, Store $store, float $qty): void
    {
        DB::transaction(function () use ($product, $store, $qty): void {
            $stock = $this->lock($product, $store);
            $stock->update(['qty_reserved' => round((float) $stock->qty_reserved + $qty, 3)]);
        });
    }

    public function release(Product $product, Store $store, float $qty): void
    {
        DB::transaction(function () use ($product, $store, $qty): void {
            $stock = $this->lock($product, $store);
            $stock->update(['qty_reserved' => max(0, round((float) $stock->qty_reserved - $qty, 3))]);
        });
    }

    /**
     * Inside a transaction only.
     */
    public function lock(Product $product, Store $store): ProductStock
    {
        return ProductStock::query()->where('product_id', $product->id)->where('store_id', $store->id)->lockForUpdate()->firstOrFail();
    }

    private function qty(float $qty): string
    {
        return rtrim(rtrim(number_format($qty, 3, '.', ''), '0'), '.');
    }
}
