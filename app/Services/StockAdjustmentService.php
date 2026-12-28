<?php

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use App\Models\Lookups\AdjustmentMode;
use App\Models\Lookups\AdjustmentReason;
use App\Models\Lookups\DocumentType;
use App\Models\Lookups\StockBucket;
use App\Models\Lookups\StockMovementType;
use App\Models\Product;
use App\Models\StockAdjustment;
use App\Models\Store;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class StockAdjustmentService
{
    public function __construct(
        private DocumentNumberService $numbers,
        private StockService $stock,
    ) {}

    /**
     * Post a counted quantity or a ± change to a store's sellable stock (ADJ-…).
     */
    public function adjust(User $user, Store $store, Product $product, string $mode, float $qty, string $reason, ?string $note = null): StockAdjustment
    {
        return DB::transaction(function () use ($user, $store, $product, $mode, $qty, $reason, $note): StockAdjustment {
            $before = (float) $this->stock->lock($product, $store)->qty_on_hand;
            $change = $mode === AdjustmentMode::COUNT ? round($qty - $before, 3) : round($qty, 3);
            $after = round($before + $change, 3);

            if (abs($change) < 0.0005) {
                throw new BusinessRuleException('No change to post.', ['qty' => ['The counted quantity matches the system.']]);
            }

            if ($after < 0) {
                throw new BusinessRuleException('Stock can’t go below 0.', ['qty' => ['Stock can’t go below 0.']]);
            }

            if (! $product->is_decimal_qty && floor($qty) !== $qty) {
                throw new BusinessRuleException("{$product->name} is counted in whole {$product->unit}s.", ['qty' => ['Whole numbers only.']]);
            }

            $adjustment = StockAdjustment::query()->create([
                'number' => $this->numbers->next(DocumentType::ADJUSTMENT, $store),
                'store_id' => $store->id,
                'product_id' => $product->id,
                'mode' => $mode,
                'counted_qty' => $mode === AdjustmentMode::COUNT ? $qty : null,
                'qty_before' => $before,
                'qty_change' => $change,
                'qty_after' => $after,
                'reason' => $reason,
                'note' => $note,
                'user_id' => $user->id,
            ]);

            $this->stock->move(
                $product, $store, StockMovementType::ADJUSTMENT, StockBucket::SELLABLE, $change, $user,
                $adjustment, $adjustment->number, trim(AdjustmentReason::label($reason).($note ? ' · '.$note : '')),
            );

            return $adjustment;
        });
    }

    /**
     * Damaged units that passed inspection go back to sellable stock.
     */
    public function restoreDamaged(User $user, Store $store, Product $product, ?float $qty = null): string
    {
        return DB::transaction(function () use ($user, $store, $product, $qty): string {
            $amount = $this->damagedAmount($store, $product, $qty);
            $number = $this->numbers->next(DocumentType::ADJUSTMENT, $store);

            $this->stock->move($product, $store, StockMovementType::DAMAGED_RESTORE, StockBucket::DAMAGED, -$amount, $user, referenceNumber: $number, note: 'Passed inspection');
            $this->stock->move($product, $store, StockMovementType::DAMAGED_RESTORE, StockBucket::SELLABLE, $amount, $user, referenceNumber: $number, note: 'Passed inspection');

            return $number;
        });
    }

    /**
     * Damaged units are written off at average cost and leave the books.
     */
    public function writeOffDamaged(User $user, Store $store, Product $product, ?float $qty = null): string
    {
        return DB::transaction(function () use ($user, $store, $product, $qty): string {
            $amount = $this->damagedAmount($store, $product, $qty);
            $number = $this->numbers->next(DocumentType::ADJUSTMENT, $store);

            $this->stock->move($product, $store, StockMovementType::WRITE_OFF, StockBucket::DAMAGED, -$amount, $user, referenceNumber: $number, note: 'Written off · damaged');

            return $number;
        });
    }

    private function damagedAmount(Store $store, Product $product, ?float $qty): float
    {
        $damaged = (float) $this->stock->lock($product, $store)->qty_damaged;
        $amount = $qty ?? $damaged;

        if ($amount <= 0 || $amount > $damaged + 0.0005) {
            throw new BusinessRuleException("Only {$damaged} {$product->unit} of {$product->name} are in Damaged.", ['qty' => ['More than is in Damaged.']]);
        }

        return $amount;
    }
}
