<?php

use App\Data\RequiredAuthorization;
use App\Exceptions\BusinessRuleException;
use App\Models\Lookups\AuthorizationAction;
use App\Models\OwnerAuthorization;
use App\Models\Product;
use App\Services\OwnerAuthorizationService;
use Illuminate\Support\Facades\RateLimiter;

beforeEach(function () {
    $this->owner = makeOwner(['name' => 'Ana Reyes']);
    $this->clerk = actingAsClerk();
    RateLimiter::clear('owner-pin:'.$this->clerk->id);
    $this->product = Product::factory()->create();
});

function pinPayload(array $overrides = []): array
{
    return [
        'pin' => '1234',
        'action' => 'discount_over_limit',
        'reason' => 'Bulk or regular buyer',
        'context' => ['product_id' => test()->product->id, 'discount_pct' => 10],
        ...$overrides,
    ];
}

it('issues a numbered, short-lived authorization when the Owner PIN is right', function () {
    $this->postJson('/api/v1/authorizations', pinPayload())
        ->assertCreated()
        ->assertJsonPath('action', 'discount_over_limit')
        ->assertJsonPath('authorized_by.name', 'Ana Reyes')
        ->assertJsonPath('number', 'AUTH-MAIN-'.now()->year.'-00001');

    $auth = OwnerAuthorization::query()->sole();
    expect($auth->requested_by)->toBe($this->clerk->id)
        ->and($auth->expires_at->isFuture())->toBeTrue()
        ->and($auth->used_at)->toBeNull();
});

it('counts down tries and locks the pad after three wrong PINs', function () {
    $this->postJson('/api/v1/authorizations', pinPayload(['pin' => '0000']))
        ->assertUnprocessable()->assertJsonPath('tries_left', 2);
    $this->postJson('/api/v1/authorizations', pinPayload(['pin' => '0000']))
        ->assertUnprocessable()->assertJsonPath('tries_left', 1);
    $this->postJson('/api/v1/authorizations', pinPayload(['pin' => '0000']))
        ->assertStatus(423);

    $this->postJson('/api/v1/authorizations', pinPayload())->assertStatus(423);
    expect(OwnerAuthorization::query()->count())->toBe(0);
});

it('does not accept the PIN of a deactivated owner', function () {
    $this->owner->update(['is_active' => false]);

    $this->postJson('/api/v1/authorizations', pinPayload())->assertUnprocessable();
});

it('requires a reason and a 4-digit PIN', function () {
    $this->postJson('/api/v1/authorizations', pinPayload(['reason' => '', 'pin' => '12']))
        ->assertJsonValidationErrors(['reason', 'pin']);
});

it('consumes a matching authorization once', function () {
    $service = app(OwnerAuthorizationService::class);
    $auth = $service->authorizeWithPin($this->clerk, mainStore(), '1234', AuthorizationAction::DISCOUNT_OVER_LIMIT, 'Price match', ['product_id' => $this->product->id, 'discount_pct' => 10]);
    $need = new RequiredAuthorization(AuthorizationAction::DISCOUNT_OVER_LIMIT, '10% discount', productId: $this->product->id, thresholds: ['discount_pct' => 10]);

    $service->consume($this->clerk, mainStore(), [$need], [$auth->id], $this->product);

    expect($auth->fresh()->used_at)->not->toBeNull();
    expect(fn () => $service->consume($this->clerk, mainStore(), [$need], [$auth->id], $this->product))
        ->toThrow(BusinessRuleException::class);
});

it('does not stretch an authorization beyond what the Owner approved', function () {
    $service = app(OwnerAuthorizationService::class);
    $auth = $service->authorizeWithPin($this->clerk, mainStore(), '1234', AuthorizationAction::DISCOUNT_OVER_LIMIT, 'Price match', ['product_id' => $this->product->id, 'discount_pct' => 10]);

    $tooMuch = new RequiredAuthorization(AuthorizationAction::DISCOUNT_OVER_LIMIT, '15%', productId: $this->product->id, thresholds: ['discount_pct' => 15]);
    $otherProduct = new RequiredAuthorization(AuthorizationAction::DISCOUNT_OVER_LIMIT, '10%', productId: $this->product->id + 1, thresholds: ['discount_pct' => 10]);
    $otherAction = new RequiredAuthorization(AuthorizationAction::OVER_STOCK, 'over', productId: $this->product->id, thresholds: ['qty' => 1]);

    expect($service->matches($auth, $tooMuch))->toBeFalse()
        ->and($service->matches($auth, $otherProduct))->toBeFalse()
        ->and($service->matches($auth, $otherAction))->toBeFalse();
});

it('ignores expired authorizations and ones issued to another clerk', function () {
    $service = app(OwnerAuthorizationService::class);
    $need = new RequiredAuthorization(AuthorizationAction::VOID, 'void', saleId: 7);
    $expired = $service->authorizeWithPin($this->clerk, mainStore(), '1234', AuthorizationAction::VOID, 'Duplicate sale', ['sale_id' => 7]);
    $expired->update(['expires_at' => now()->subMinute()]);
    $someoneElse = $service->authorizeWithPin(makeClerk(), mainStore(), '1234', AuthorizationAction::VOID, 'Duplicate sale', ['sale_id' => 7]);

    expect(fn () => $service->consume($this->clerk, mainStore(), [$need], [$expired->id, $someoneElse->id], $this->product))
        ->toThrow(BusinessRuleException::class);
});

it('logs an owner acting alone as a self-approved authorization', function () {
    $service = app(OwnerAuthorizationService::class);
    $need = new RequiredAuthorization(AuthorizationAction::OVER_STOCK, 'over', productId: $this->product->id, thresholds: ['qty' => 3]);

    $service->consume($this->owner, mainStore(), [$need], [], $this->product, 'Stock count is wrong');

    $auth = OwnerAuthorization::query()->sole();
    expect($auth->authorized_by)->toBe($this->owner->id)
        ->and($auth->reason)->toBe('Stock count is wrong')
        ->and($auth->used_at)->not->toBeNull();
});
