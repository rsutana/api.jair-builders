<?php

namespace App\Services;

use App\Data\QuoteLine;
use App\Data\RequiredAuthorization;
use App\Data\SaleQuote;
use App\Enums\AuthorizationAction;
use App\Enums\NegativeStockPolicy;
use App\Exceptions\BusinessRuleException;
use App\Models\Customer;
use App\Models\Product;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

/**
 * The one place selling prices, discounts, VAT and the overrides a cart needs are worked out.
 */
class PricingService
{
    public function __construct(private SettingsService $settings) {}

    public function unitPrice(Product $product, float $qty): float
    {
        if ($product->wholesale_price !== null && $product->wholesale_min_qty !== null && $qty >= (float) $product->wholesale_min_qty) {
            return (float) $product->wholesale_price;
        }

        return (float) $product->price;
    }

    /**
     * @param  list<array{product_id: int, qty: float|int|string, discount_pct?: float|int|string|null}>  $lines
     */
    public function quote(User $cashier, Customer $customer, array $lines, bool $lockProducts = false): SaleQuote
    {
        $settings = $this->settings->current();
        $ids = array_map(fn (array $line): int => (int) $line['product_id'], $lines);

        /** @var Collection<int, Product> $products */
        $products = Product::query()
            ->whereIn('id', $ids)
            ->when($lockProducts, fn ($query) => $query->lockForUpdate())
            ->get()
            ->keyBy('id');

        $quoteLines = [];
        $required = [];
        $blocked = [];
        $clerkLimit = (float) $settings->clerk_discount_limit;
        $seen = [];

        foreach ($lines as $index => $line) {
            $product = $products->get((int) $line['product_id']);
            $qty = round((float) $line['qty'], 3);
            $discountPct = round((float) ($line['discount_pct'] ?? 0), 2);

            if ($product === null || ! $product->is_active) {
                throw new BusinessRuleException('A product in the cart is no longer sold.', ["lines.{$index}.product_id" => ['Product not available.']]);
            }

            if (isset($seen[$product->id])) {
                throw new BusinessRuleException("{$product->name} is in the cart twice.", ["lines.{$index}.product_id" => ['Duplicate line.']]);
            }
            $seen[$product->id] = true;

            if (! $product->is_decimal_qty && floor($qty) !== $qty) {
                throw new BusinessRuleException("{$product->name} is sold in whole {$product->unit->value}s.", ["lines.{$index}.qty" => ['Whole numbers only.']]);
            }

            $unitPrice = $this->unitPrice($product, $qty);
            $gross = round($unitPrice * $qty, 2);
            $discountAmount = round($gross * $discountPct / 100, 2);
            $lineTotal = round($gross - $discountAmount, 2);
            $effective = $qty > 0 ? $lineTotal / $qty : 0;
            $isOverStock = $qty > $product->availableQty() + 0.0005;
            $isBelowMin = $discountPct > 0 && $effective + 0.0001 < (float) $product->min_price;

            if ($discountPct > $clerkLimit && $this->settings->isPinRequired(AuthorizationAction::DiscountOverLimit)) {
                $required[] = new RequiredAuthorization(
                    AuthorizationAction::DiscountOverLimit,
                    "{$this->pct($discountPct)} discount on {$product->name} (₱".number_format($discountAmount, 2).' off). Clerk limit is '.$this->pct($clerkLimit).'.',
                    productId: $product->id,
                    thresholds: ['discount_pct' => $discountPct],
                    amount: $discountAmount,
                );
            }

            if ($isBelowMin && $this->settings->isPinRequired(AuthorizationAction::BelowMinPrice)) {
                $required[] = new RequiredAuthorization(
                    AuthorizationAction::BelowMinPrice,
                    "{$product->name} at ₱".number_format($effective, 2).' is below the minimum price of ₱'.number_format((float) $product->min_price, 2).'.',
                    productId: $product->id,
                    thresholds: ['discount_pct' => $discountPct],
                    amount: round(((float) $product->min_price - $effective) * $qty, 2),
                );
            }

            if ($isOverStock) {
                $message = "Sell {$this->qty($qty)} {$product->unit->value} of {$product->name} with only {$this->qty($product->availableQty())} available.";

                if ($settings->negative_stock_policy === NegativeStockPolicy::Block) {
                    $blocked[] = $message.' Selling below zero is turned off.';
                } elseif ($this->settings->isPinRequired(AuthorizationAction::OverStock)) {
                    $required[] = new RequiredAuthorization(
                        AuthorizationAction::OverStock,
                        $message.' Stock will be flagged for review.',
                        productId: $product->id,
                        thresholds: ['qty' => $qty],
                    );
                }
            }

            $quoteLines[] = new QuoteLine($product, $qty, (float) $product->price, $unitPrice, $gross, $discountPct, $discountAmount, $lineTotal, $unitPrice < (float) $product->price, $isOverStock, $isBelowMin);
        }

        $subtotal = round(array_sum(array_map(fn (QuoteLine $line): float => $line->gross, $quoteLines)), 2);
        $discountTotal = round(array_sum(array_map(fn (QuoteLine $line): float => $line->discountAmount, $quoteLines)), 2);
        $net = round($subtotal - $discountTotal, 2);
        $rate = $this->settings->vatRate();
        $inclusive = (bool) $settings->is_vat_inclusive;

        if ($rate <= 0) {
            $vat = 0.0;
            $total = $net;
        } elseif ($inclusive) {
            $total = $net;
            $vat = round($total - $total / (1 + $rate / 100), 2);
        } else {
            $vat = round($net * $rate / 100, 2);
            $total = round($net + $vat, 2);
        }

        return new SaleQuote($customer, $quoteLines, $subtotal, $discountTotal, $net, $vat, $total, $rate, $inclusive, $required, $blocked);
    }

    private function pct(float $value): string
    {
        return rtrim(rtrim(number_format($value, 2), '0'), '.').'%';
    }

    private function qty(float $value): string
    {
        return rtrim(rtrim(number_format($value, 3, '.', ''), '0'), '.');
    }
}
