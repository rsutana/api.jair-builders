<?php

use App\Models\Customer;
use App\Models\Lookups\Role;
use App\Models\Product;
use App\Models\Sale;
use App\Models\User;

beforeEach(function () {
    seedStore();
    $this->owner = actingAsOwner();
});

it('lists roles with their permissions and user counts', function () {
    makeClerk();

    $this->getJson('/api/v1/roles')
        ->assertOk()
        ->assertJsonPath('0.code', 'owner')
        ->assertJsonPath('1.code', 'clerk')
        ->assertJsonPath('1.user_count', 1)
        ->assertJsonPath('1.permissions', ['create-returns', 'quick-add-customers', 'use-pos', 'view-own-sales']);
});

it('creates a supervisor role whose users can approve overrides with their own PIN', function () {
    $this->postJson('/api/v1/roles', ['name' => 'Supervisor', 'permissions' => ['use-pos', 'view-own-sales', 'view-all-sales', 'authorize-overrides']])
        ->assertCreated()
        ->assertJsonPath('code', 'supervisor');

    $this->postJson('/api/v1/users', ['name' => 'Sam Supervisor', 'username' => 'sam', 'role' => 'supervisor', 'pin' => '7391'])->assertCreated();
    $sam = User::query()->where('username', 'sam')->sole();
    expect($sam->hasPermission('view-all-sales'))->toBeTrue()
        ->and($sam->hasPermission('manage-products'))->toBeFalse();

    $clerk = makeClerk();
    $this->actingAs($clerk)->postJson('/api/v1/authorizations', [
        'pin' => '7391', 'action' => 'discount_over_limit', 'reason' => 'Price match', 'context' => ['product_id' => Product::factory()->create()->id, 'discount_pct' => 10],
    ])->assertCreated()->assertJsonPath('authorized_by.name', 'Sam Supervisor');

    $sam->update(['must_change_password' => false]);
    $this->actingAs($sam)->getJson('/api/v1/products')->assertOk();
    $this->getJson('/api/v1/purchase-orders')->assertForbidden();
});

it('changes what clerks may do by editing the clerk role', function () {
    $clerk = makeClerk();
    $this->actingAs($clerk)->getJson('/api/v1/dashboard')->assertForbidden();

    $this->actingAs($this->owner)->patchJson('/api/v1/roles/clerk', ['permissions' => ['use-pos', 'view-own-sales', 'view-reports']])->assertOk();

    $this->actingAs($clerk)->getJson('/api/v1/dashboard')->assertOk();
    $this->getJson('/api/v1/me')->assertJsonFragment(['permissions' => ['use-pos', 'view-own-sales', 'view-reports']]);
});

it('keeps the owner role whole and refuses to strand user management', function () {
    $this->patchJson('/api/v1/roles/owner', ['permissions' => ['use-pos']])->assertUnprocessable();
    $this->patchJson('/api/v1/roles/owner', ['is_active' => false])->assertUnprocessable();
    $this->deleteJson('/api/v1/roles/clerk')->assertUnprocessable();
});

it('deletes an unused custom role but not one still assigned', function () {
    $this->postJson('/api/v1/roles', ['name' => 'Stock Keeper', 'permissions' => ['manage-stock']])->assertCreated();
    $keeper = User::factory()->create(['role' => 'stock_keeper']);

    $this->deleteJson('/api/v1/roles/stock_keeper')->assertUnprocessable();
    $keeper->update(['role' => Role::CLERK]);
    $this->deleteJson('/api/v1/roles/stock_keeper')->assertNoContent();
});

it('lets a void-past-sales permission decide same-day voids instead of the role name', function () {
    $product = Product::factory()->withStock(5)->create();
    $saleId = $this->postJson('/api/v1/sales', ['customer_id' => Customer::walkIn()->id, 'lines' => [cartLine($product, 1)], 'payment_method' => 'cash', 'amount_received' => 9999])->json('id');
    Sale::query()->whereKey($saleId)->update(['created_at' => now()->subDays(2)]);

    $this->getJson("/api/v1/sales/{$saleId}")->assertJsonPath('can_void', true);

    $this->postJson('/api/v1/roles', ['name' => 'Auditor', 'permissions' => ['view-all-sales', 'view-own-sales', 'manage-users']])->assertCreated();
    $this->actingAs(User::factory()->create(['role' => 'auditor']))->getJson("/api/v1/sales/{$saleId}")->assertJsonPath('can_void', false);
});

it('is admin-only', function () {
    actingAsClerk();

    $this->getJson('/api/v1/roles')->assertForbidden();
    $this->postJson('/api/v1/roles', ['name' => 'x', 'permissions' => []])->assertForbidden();
});
