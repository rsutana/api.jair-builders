<?php

namespace App\Services;

use App\Enums\AdjustmentMode;
use App\Enums\AdjustmentReason;
use App\Enums\DocumentType;
use App\Enums\StockBucket;
use App\Enums\StockMovementType;
use App\Exceptions\BusinessRuleException;
use App\Models\Product;
use App\Models\StockAdjustment;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class StockAdjustmentService
{
    public function __construct(
        private DocumentNumberService $numbers,
        private StockService $stock,
    ) {}

    /**
     * Post a counted quantity or a ± change to sellable stock (ADJ-…).
     */
    public function adjust(User $user, Product $product, AdjustmentMode $mode, float $qty, AdjustmentReason $reason, ?string $note = null): StockAdjustment
    {
        return DB::transaction(function () use ($user, $product, $mode, $qty, $reason, $note): StockAdjustment {
            $locked = Product::query()->lockForUpdate()->findOrFail($product->id);
            $before = (float) $locked->qty_on_hand;
            $change = $mode === AdjustmentMode::Count ? round($qty - $before, 3) : round($qty, 3);
            $after = round($before + $change, 3);

            if (abs($change) < 0.0005) {
                throw new BusinessRuleException('No change to post.', ['qty' => ['The counted quantity matches the system.']]);
            }

            if ($after < 0) {
                throw new BusinessRuleException('Stock can’t go below 0.', ['qty' => ['Stock can’t go below 0.']]);
            }

            if (! $locked->is_decimal_qty && floor($qty) !== $qty) {
                throw new BusinessRuleException("{$locked->name} is counted in whole {$locked->unit->value}s.", ['qty' => ['Whole numbers only.']]);
            }

            $adjustment = StockAdjustment::query()->create([
                'number' => $this->numbers->next(DocumentType::Adjustment),
                'product_id' => $locked->id,
                'mode' => $mode,
                'counted_qty' => $mode === AdjustmentMode::Count ? $qty : null,
                'qty_before' => $before,
                'qty_change' => $change,
                'qty_after' => $after,
                'reason' => $reason,
                'note' => $note,
                'user_id' => $user->id,
            ]);

            $this->stock->move(
                $locked, StockMovementType::Adjustment, StockBucket::Sellable, $change, $user,
                $adjustment, $adjustment->number, trim($reason->label().($note ? ' · '.$note : '')),
            );

            return $adjustment;
        });
    }

    /**
     * Damaged units that passed inspection go back to sellable stock.
     */
    public function restoreDamaged(User $user, Product $product, ?float $qty = null): string
    {
        return DB::transaction(function () use ($user, $product, $qty): string {
            $amount = $this->damagedAmount($product, $qty);
            $number = $this->numbers->next(DocumentType::Adjustment);

            $this->stock->move($product, StockMovementType::DamagedRestore, StockBucket::Damaged, -$amount, $user, referenceNumber: $number, note: 'Passed inspection');
            $this->stock->move($product, StockMovementType::DamagedRestore, StockBucket::Sellable, $amount, $user, referenceNumber: $number, note: 'Passed inspection');

            return $number;
        });
    }

    /**
     * Damaged units are written off at average cost and leave the books.
     */
    public function writeOffDamaged(User $user, Product $product, ?float $qty = null): string
    {
        return DB::transaction(function () use ($user, $product, $qty): string {
            $amount = $this->damagedAmount($product, $qty);
            $number = $this->numbers->next(DocumentType::Adjustment);

            $this->stock->move($product, StockMovementType::WriteOff, StockBucket::Damaged, -$amount, $user, referenceNumber: $number, note: 'Written off · damaged');

            return $number;
        });
    }

    private function damagedAmount(Product $product, ?float $qty): float
    {
        $damaged = (float) Product::query()->whereKey($product->id)->value('qty_damaged');
        $amount = $qty ?? $damaged;

        if ($amount <= 0 || $amount > $damaged + 0.0005) {
            throw new BusinessRuleException("Only {$damaged} {$product->unit->value} of {$product->name} are in Damaged.", ['qty' => ['More than is in Damaged.']]);
        }

        return $amount;
    }
}
