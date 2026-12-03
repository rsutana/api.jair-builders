<?php

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use App\Models\Product;

/**
 * Store-generated EAN-13 barcodes in the in-store range (first digit 2), so they never clash with maker barcodes.
 */
class BarcodeService
{
    public static function checkDigit(string $twelveDigits): string
    {
        $sum = 0;

        foreach (str_split($twelveDigits) as $index => $digit) {
            $sum += (int) $digit * ($index % 2 === 0 ? 1 : 3);
        }

        return (string) ((10 - $sum % 10) % 10);
    }

    public static function isEan13(?string $code): bool
    {
        return $code !== null
            && preg_match('/^\d{13}$/', $code) === 1
            && self::checkDigit(substr($code, 0, 12)) === $code[12];
    }

    /**
     * `2` + range digit + product id padded to 10 digits + check digit. The range digit steps 0 → 9
     * only when someone already typed the would-be code on another product.
     */
    public function forProduct(Product $product): string
    {
        $id = str_pad((string) $product->id, 10, '0', STR_PAD_LEFT);

        foreach (range(0, 9) as $range) {
            $base = '2'.$range.$id;
            $code = $base.self::checkDigit($base);

            if (! Product::query()->where('barcode', $code)->whereKeyNot($product->id)->exists()) {
                return $code;
            }
        }

        throw new BusinessRuleException('No free barcode for this product. Enter one by hand.', ['barcode' => ['No free barcode left for this product.']]);
    }

    /**
     * Give the product a generated barcode when it has none.
     */
    public function assign(Product $product): void
    {
        if ($product->barcode !== null && $product->barcode !== '') {
            return;
        }

        $product->barcode = $this->forProduct($product);
        $product->saveQuietly();
    }
}
