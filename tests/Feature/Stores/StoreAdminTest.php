<?php

use App\Models\AuditLog;
use App\Models\Product;
use App\Models\Store;
use App\Models\User;

beforeEach(function () {
    seedStore();
    $this->owner = actingAsOwner();
});

it('adds a store that starts without stock and gives every product a place in it', function () {
    $product = Product::factory()->withStock(30)->create();

    $id = $this->postJson('/api/v1/stores', ['code' => 'ant', 'name' => 'Antipolo', 'phone' => '0917 600 7788'])
        ->assertCreated()
        ->assertJsonPath('code', 'ANT')
        ->assertJsonPath('is_code_locked', false)
        ->json('id');

    $stock = stockOf($product, Store::query()->findOrFail($id));
    expect((float) $stock->qty_on_hand)->toBe(0.0)
        ->and($stock->is_stocked)->toBeFalse()
        ->and(AuditLog::query()->where('action', 'store.created')->count())->toBe(1);
});

it('refuses codes that would not read well in a document number', function (string $code) {
    $this->postJson('/api/v1/stores', ['code' => $code, 'name' => 'Antipolo'])->assertUnprocessable()->assertJsonValidationErrors('code');
})->with(['A', 'TOOLONG', 'A-1', 'main']);

it('locks the code after the first document used it', function () {
    $this->patchJson('/api/v1/stores/'.mainStore()->id, ['code' => 'QC'])->assertOk()->assertJsonPath('code', 'QC');
    sellIn(mainStore(), $this->owner, Product::factory()->create(), 1);

    $this->patchJson('/api/v1/stores/'.mainStore()->id, ['code' => 'QZN'])->assertUnprocessable()->assertJsonValidationErrors('code');
    $this->patchJson('/api/v1/stores/'.mainStore()->id, ['name' => 'Quezon City'])->assertOk()->assertJsonPath('is_code_locked', true);
});

it('closes a store only when nothing is left in it', function () {
    $branch = makeStore();
    $product = Product::factory()->withStock(5, store: $branch)->create();

    $this->patchJson("/api/v1/stores/{$branch->id}", ['is_active' => false])->assertUnprocessable()->assertJsonValidationErrors('is_active');

    stockOf($product, $branch)->update(['qty_on_hand' => 0]);
    $this->patchJson("/api/v1/stores/{$branch->id}", ['is_active' => false])->assertOk();
    $this->postJson('/api/v1/stock/adjustments', ['store_id' => $branch->id, 'product_id' => $product->id, 'mode' => 'delta', 'qty' => 5, 'reason' => 'count_correction'])
        ->assertUnprocessable()->assertJsonValidationErrors(['store_id' => 'This store is closed.']);
});

it('never closes the last open store', function () {
    $this->patchJson('/api/v1/stores/'.mainStore()->id, ['is_active' => false])->assertUnprocessable();
});

it('shows clerks the names of the stores and nothing more', function () {
    actingAsClerk();

    $this->getJson('/api/v1/stores')->assertOk()->assertExactJson([['id' => mainStore()->id, 'code' => 'MAIN', 'name' => 'Main store', 'is_active' => true]]);
    $this->postJson('/api/v1/stores', ['code' => 'ANT', 'name' => 'Antipolo'])->assertForbidden();
    $this->patchJson('/api/v1/stores/'.mainStore()->id, ['name' => 'Mine'])->assertForbidden();
});

it('assigns people to stores, which every role needs that does not see them all', function () {
    $branch = makeStore();
    $person = ['name' => 'Nico Ramos', 'username' => 'nico', 'role' => 'clerk'];

    $this->postJson('/api/v1/users', $person)->assertUnprocessable()->assertJsonValidationErrors(['store_ids' => 'Pick at least one store.']);
    $this->postJson('/api/v1/users', [...$person, 'store_ids' => []])->assertUnprocessable();
    $this->postJson('/api/v1/users', [...$person, 'store_ids' => [$branch->id]])->assertCreated()->assertJsonPath('data.store_ids', [$branch->id]);

    $nico = User::query()->where('username', 'nico')->sole();
    $this->patchJson("/api/v1/users/{$nico->id}", ['store_ids' => [mainStore()->id, $branch->id]])->assertOk()->assertJsonPath('store_ids', [mainStore()->id, $branch->id]);
    expect(AuditLog::query()->where('action', 'user.stores_changed')->sole()->new_values)->toBe(['stores' => ['MAIN', 'ANT']]);
});

it('puts new people in the only store without asking', function () {
    $this->postJson('/api/v1/users', ['name' => 'Nico Ramos', 'username' => 'nico', 'role' => 'clerk'])->assertCreated()->assertJsonPath('data.store_ids', [mainStore()->id]);
});
