<?php

use App\Models\Product;
use App\Services\BarcodeService;

it('computes the EAN-13 check digit', function (string $twelve, string $check) {
    expect(BarcodeService::checkDigit($twelve))->toBe($check);
})->with([
    ['400638133393', '1'],
    ['590123412345', '7'],
    ['200000000000', '8'],
]);

it('recognises valid EAN-13 codes only', function (?string $code, bool $valid) {
    expect(BarcodeService::isEan13($code))->toBe($valid);
})->with([
    ['4006381333931', true],
    ['4006381333932', false],
    ['400638133393', false],
    ['CEM-001', false],
    [null, false],
]);

it('builds an in-store code from the product id', function () {
    $product = Product::factory()->create(['barcode' => null]);
    $code = app(BarcodeService::class)->forProduct($product);

    expect($code)->toStartWith('20')
        ->and($code)->toHaveLength(13)
        ->and(substr($code, 2, 10))->toBe(str_pad((string) $product->id, 10, '0', STR_PAD_LEFT))
        ->and(BarcodeService::isEan13($code))->toBeTrue();
});

it('steps to the next range when the code was typed on another product', function () {
    $product = Product::factory()->create(['barcode' => null]);
    $taken = '20'.str_pad((string) $product->id, 10, '0', STR_PAD_LEFT);
    Product::factory()->create(['barcode' => $taken.BarcodeService::checkDigit($taken)]);

    app(BarcodeService::class)->assign($product);

    expect($product->refresh()->barcode)->toStartWith('21')
        ->and(BarcodeService::isEan13($product->barcode))->toBeTrue();
});

it('keeps a barcode the product already has', function () {
    $product = Product::factory()->create(['barcode' => '4800016644283']);

    app(BarcodeService::class)->assign($product);

    expect($product->refresh()->barcode)->toBe('4800016644283');
});
