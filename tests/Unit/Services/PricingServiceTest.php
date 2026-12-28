<?php

use App\Exceptions\BusinessRuleException;
use App\Models\Customer;
use App\Models\Lookups\AuthorizationAction;
use App\Models\Product;
use App\Services\PricingService;

beforeEach(function () {
    seedStore();
    $this->clerk = makeClerk();
    $this->walkIn = Customer::walkIn();
    $this->pricing = app(PricingService::class);
});

function quote(array $lines)
{
    return test()->pricing->quote(test()->clerk, mainStore(), test()->walkIn, $lines);
}

it('totals the prototype cart with 12% VAT on top', function () {
    $cement = Product::factory()->priced(285, 245)->withStock(100)->create();
    $wire = Product::factory()->decimal()->priced(28, 22)->withStock(450)->create();
    $tape = Product::factory()->priced(20, 13)->withStock(140)->create();

    $quote = quote([
        ['product_id' => $cement->id, 'qty' => 10],
        ['product_id' => $wire->id, 'qty' => 25],
        ['product_id' => $tape->id, 'qty' => 2],
    ]);

    expect($quote->subtotal)->toBe(3590.0)
        ->and($quote->vatTotal)->toBe(430.8)
        ->and($quote->total)->toBe(4020.8)
        ->and($quote->required)->toBe([]);
});

it('switches to the wholesale price from the wholesale quantity', function () {
    $cement = Product::factory()->priced(285, 245, 265)->wholesale(275, 20)->withStock(100)->create();

    expect(quote([['product_id' => $cement->id, 'qty' => 19]])->lines[0]->unitPrice)->toBe(285.0)
        ->and(quote([['product_id' => $cement->id, 'qty' => 20]])->lines[0])
        ->unitPrice->toBe(275.0)
        ->isWholesale->toBeTrue();
});

it('computes VAT inside the price when prices are VAT-inclusive, and none when not registered', function () {
    $product = Product::factory()->priced(112, 80)->withStock(10)->create();

    seedSettings(['is_vat_inclusive' => true]);
    $inclusive = quote([['product_id' => $product->id, 'qty' => 1]]);
    expect($inclusive->total)->toBe(112.0)->and($inclusive->vatTotal)->toBe(12.0);

    seedSettings(['is_vat_registered' => false]);
    $nonVat = quote([['product_id' => $product->id, 'qty' => 1]]);
    expect($nonVat->total)->toBe(112.0)->and($nonVat->vatTotal)->toBe(0.0);
});

it('needs the Owner PIN for discounts above the clerk limit', function () {
    $product = Product::factory()->priced(285, 245, 200)->withStock(100)->create();

    expect(quote([['product_id' => $product->id, 'qty' => 10, 'discount_pct' => 5]])->required)->toBe([]);

    $required = quote([['product_id' => $product->id, 'qty' => 10, 'discount_pct' => 10]])->required;
    expect($required)->toHaveCount(1)
        ->and($required[0]->action)->toBe(AuthorizationAction::DISCOUNT_OVER_LIMIT)
        ->and($required[0]->thresholds)->toBe(['discount_pct' => 10.0]);
});

it('needs the Owner PIN when a discount goes below the minimum price', function () {
    $product = Product::factory()->priced(285, 245, 280)->withStock(100)->create();

    $required = quote([['product_id' => $product->id, 'qty' => 1, 'discount_pct' => 2]])->required;

    expect(collect($required)->pluck('action')->all())->toBe([AuthorizationAction::BELOW_MIN_PRICE]);
});

it('flags selling over the available quantity, counting held stock as taken', function () {
    $lumber = Product::factory()->priced(120, 95)->withStock(8, reserved: 2)->create();

    $quote = quote([['product_id' => $lumber->id, 'qty' => 7]]);

    expect($quote->lines[0]->isOverStock)->toBeTrue()
        ->and($quote->required[0]->action)->toBe(AuthorizationAction::OVER_STOCK);
});

it('blocks over-stock sales outright when the policy says always block', function () {
    seedSettings(['negative_stock_policy' => 'block']);
    $lumber = Product::factory()->withStock(1)->create();

    $quote = quote([['product_id' => $lumber->id, 'qty' => 2]]);

    expect($quote->blocked)->toHaveCount(1)->and($quote->required)->toBe([]);
});

it('skips a PIN rule the Owner switched off', function () {
    AuthorizationAction::query()->findOrFail(AuthorizationAction::DISCOUNT_OVER_LIMIT)->update(['is_pin_required' => false]);
    $product = Product::factory()->priced(285, 245, 200)->withStock(100)->create();

    expect(quote([['product_id' => $product->id, 'qty' => 1, 'discount_pct' => 10]])->required)->toBe([]);
});

it('refuses fractions of whole-unit products and inactive products', function () {
    $hammer = Product::factory()->withStock(10)->create();
    $gone = Product::factory()->create(['is_active' => false]);

    expect(fn () => quote([['product_id' => $hammer->id, 'qty' => 1.5]]))->toThrow(BusinessRuleException::class);
    expect(fn () => quote([['product_id' => $gone->id, 'qty' => 1]]))->toThrow(BusinessRuleException::class);
});
