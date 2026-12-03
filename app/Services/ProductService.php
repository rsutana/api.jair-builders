<?php

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use App\Models\Lookups\AdjustmentMode;
use App\Models\Lookups\AdjustmentReason;
use App\Models\Lookups\DocumentType;
use App\Models\PriceChange;
use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ProductService
{
    public function __construct(
        private DocumentNumberService $numbers,
        private StockAdjustmentService $adjustments,
        private BarcodeService $barcodes,
    ) {}

    /**
     * @param  array<string, mixed>  $data  validated StoreProductRequest data
     */
    public function create(User $user, array $data): Product
    {
        return DB::transaction(function () use ($user, $data): Product {
            $openingQty = (float) ($data['opening_qty'] ?? 0);
            unset($data['opening_qty']);

            $product = Product::query()->create([
                ...$data,
                'sku' => strtoupper(trim((string) $data['sku'])),
                'min_price' => $data['min_price'] ?? $data['price'],
            ]);

            $this->barcodes->assign($product);

            PriceChange::query()->create([
                'number' => $this->numbers->next(DocumentType::PRICE_CHANGE),
                'product_id' => $product->id,
                'old_price' => null,
                'new_price' => $product->price,
                'new_min_price' => $product->min_price,
                'user_id' => $user->id,
            ]);

            if ($openingQty > 0) {
                $this->adjustments->adjust($user, $product, AdjustmentMode::DELTA, $openingQty, AdjustmentReason::OPENING_BALANCE, 'Opening balance');
            }

            return $product->refresh();
        });
    }

    /**
     * Change the selling price (and optionally the minimum price), logged as PRC-….
     */
    public function changePrice(User $user, Product $product, float $price, ?float $minPrice = null): PriceChange
    {
        $newMin = $minPrice ?? (float) $product->min_price;

        if ($newMin > $price) {
            throw new BusinessRuleException(
                'The price is below the minimum price. Lower the minimum price too if this is intended.',
                ['min_price' => ['Minimum price can’t be above the selling price.']],
            );
        }

        if (abs($price - (float) $product->price) < 0.005 && abs($newMin - (float) $product->min_price) < 0.005) {
            throw new BusinessRuleException('Nothing changed.', ['price' => ['Enter a different price.']]);
        }

        return DB::transaction(function () use ($user, $product, $price, $newMin): PriceChange {
            $change = PriceChange::query()->create([
                'number' => $this->numbers->next(DocumentType::PRICE_CHANGE),
                'product_id' => $product->id,
                'old_price' => $product->price,
                'new_price' => $price,
                'old_min_price' => $product->min_price,
                'new_min_price' => $newMin,
                'user_id' => $user->id,
            ]);

            $product->update(['price' => $price, 'min_price' => $newMin]);

            return $change;
        });
    }
}
