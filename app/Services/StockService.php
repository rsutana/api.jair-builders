<?php

namespace App\Services;

use App\Enums\StockBucket;
use App\Enums\StockMovementType;
use App\Exceptions\BusinessRuleException;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * The only place product quantities change. Every change writes one ledger row.
 */
class StockService
{
    public function move(
        Product $product,
        StockMovementType $type,
        StockBucket $bucket,
        float $qtyChange,
        ?User $user = null,
        ?Model $reference = null,
        ?string $referenceNumber = null,
        ?string $note = null,
        ?float $unitCost = null,
        bool $allowNegative = false,
    ): StockMovement {
        return DB::transaction(function () use ($product, $type, $bucket, $qtyChange, $user, $reference, $referenceNumber, $note, $unitCost, $allowNegative): StockMovement {
            $locked = Product::query()->lockForUpdate()->findOrFail($product->id);
            $column = $bucket === StockBucket::Damaged ? 'qty_damaged' : 'qty_on_hand';
            $after = round((float) $locked->{$column} + $qtyChange, 3);

            if ($after < 0 && ($bucket === StockBucket::Damaged || ! $allowNegative)) {
                throw new BusinessRuleException(
                    "{$locked->name} would go below zero ({$this->qty($after)} {$locked->unit->value}).",
                    ['qty' => ['Stock can’t go below 0.']],
                );
            }

            $locked->forceFill([$column => $after])->save();
            $product->setRawAttributes($locked->getAttributes(), true);

            return StockMovement::query()->create([
                'product_id' => $locked->id,
                'type' => $type,
                'bucket' => $bucket,
                'qty_change' => $qtyChange,
                'balance_after' => $after,
                'unit_cost' => $unitCost ?? ($locked->average_cost !== null ? (float) $locked->average_cost : null),
                'reference_type' => $reference?->getMorphClass(),
                'reference_id' => $reference?->getKey(),
                'reference_number' => $referenceNumber,
                'user_id' => $user?->id,
                'note' => $note,
            ]);
        });
    }

    public function reserve(Product $product, float $qty): void
    {
        Product::query()->whereKey($product->id)->increment('qty_reserved', $qty);
    }

    public function release(Product $product, float $qty): void
    {
        DB::transaction(function () use ($product, $qty): void {
            $locked = Product::query()->lockForUpdate()->findOrFail($product->id);
            $locked->forceFill(['qty_reserved' => max(0, round((float) $locked->qty_reserved - $qty, 3))])->save();
        });
    }

    private function qty(float $qty): string
    {
        return rtrim(rtrim(number_format($qty, 3, '.', ''), '0'), '.');
    }
}
