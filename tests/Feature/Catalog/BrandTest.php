<?php

use App\Models\AuditLog;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\User;

beforeEach(function () {
    seedStore();
    $this->tibay = Brand::factory()->create(['name' => 'Tibay']);
    actingAsOwner();
});

it('lists brands from A to Z with their product count', function () {
    Brand::factory()->create(['name' => 'Agos']);
    Product::factory()->count(2)->for($this->tibay)->create();

    $this->getJson('/api/v1/brands')
        ->assertOk()
        ->assertJsonPath('0.name', 'Agos')
        ->assertJsonPath('0.product_count', 0)
        ->assertJsonPath('1.name', 'Tibay')
        ->assertJsonPath('1.product_count', 2);
});

it('creates a brand and logs it', function () {
    $this->postJson('/api/v1/brands', ['name' => ' Kidlat '])->assertCreated()->assertJsonPath('name', 'Kidlat');

    expect(AuditLog::query()->where('action', 'brand.created')->count())->toBe(1);
});

it('refuses a brand name that is missing, taken or too long', function (?string $name) {
    $this->postJson('/api/v1/brands', ['name' => $name])->assertUnprocessable()->assertJsonValidationErrors('name');
})->with([
    'missing' => [null],
    'taken' => ['Tibay'],
    'too long' => [str_repeat('a', 121)],
]);

it('renames a brand and logs the old name', function () {
    $this->patchJson("/api/v1/brands/{$this->tibay->id}", ['name' => 'Tibay Pro'])->assertOk()->assertJsonPath('name', 'Tibay Pro');

    expect(AuditLog::query()->where('action', 'brand.updated')->sole()->old_values)->toMatchArray(['name' => 'Tibay']);
});

it('accepts an unchanged name but not one another brand has', function () {
    $agos = Brand::factory()->create(['name' => 'Agos']);

    $this->patchJson("/api/v1/brands/{$agos->id}", ['name' => 'Agos'])->assertOk();
    $this->patchJson("/api/v1/brands/{$agos->id}", ['name' => 'Tibay'])->assertUnprocessable()->assertJsonValidationErrors('name');
});

it('deletes an unused brand', function () {
    $this->deleteJson("/api/v1/brands/{$this->tibay->id}")->assertNoContent();

    $this->assertModelMissing($this->tibay);
    expect(AuditLog::query()->where('action', 'brand.deleted')->sole()->old_values)->toMatchArray(['name' => 'Tibay']);
});

it('refuses to delete a brand that still has products, even inactive ones', function () {
    Product::factory()->for($this->tibay)->create(['is_active' => false]);

    $this->deleteJson("/api/v1/brands/{$this->tibay->id}")
        ->assertUnprocessable()
        ->assertJsonPath('message', '1 product still uses “Tibay”. Change its brand first.');

    $this->assertModelExists($this->tibay);
});

it('lets clerks read brands but not change them', function () {
    actingAsClerk();

    $this->getJson('/api/v1/brands')->assertOk()->assertJsonPath('0.name', 'Tibay');
    $this->postJson('/api/v1/brands', ['name' => 'Agos'])->assertForbidden();
    $this->patchJson("/api/v1/brands/{$this->tibay->id}", ['name' => 'Agos'])->assertForbidden();
    $this->deleteJson("/api/v1/brands/{$this->tibay->id}")->assertForbidden();
});

it('lets a role that only manages products add brands but not rename or delete them', function () {
    $this->postJson('/api/v1/roles', ['name' => 'Encoder', 'permissions' => ['manage-products']])->assertCreated();
    $this->actingAs(User::factory()->create(['role' => 'encoder']));

    $this->postJson('/api/v1/brands', ['name' => 'Agos'])->assertCreated();
    $this->patchJson("/api/v1/brands/{$this->tibay->id}", ['name' => 'Tibay Pro'])->assertForbidden();
    $this->deleteJson("/api/v1/brands/{$this->tibay->id}")->assertForbidden();
});

it('puts a brand in several categories, changes them and takes them all away', function () {
    [$tools, $paint] = Category::factory()->count(2)->sequence(['name' => 'Tools', 'slug' => 'tools', 'sort_order' => 1], ['name' => 'Paint', 'slug' => 'paint', 'sort_order' => 2])->create();

    $id = $this->postJson('/api/v1/brands', ['name' => 'Panday', 'category_ids' => [$tools->id, $paint->id]])
        ->assertCreated()
        ->assertJsonPath('category_ids', [$tools->id, $paint->id])
        ->json('id');

    $this->patchJson("/api/v1/brands/{$id}", ['category_ids' => [$paint->id]])->assertOk()->assertJsonPath('name', 'Panday')->assertJsonPath('category_ids', [$paint->id]);
    $audit = AuditLog::query()->where('action', 'brand.updated')->sole();
    expect($audit->old_values['categories'])->toBe(['Tools', 'Paint'])->and($audit->new_values['categories'])->toBe(['Paint']);

    $this->patchJson("/api/v1/brands/{$id}", ['name' => 'Panday Pro'])->assertOk()->assertJsonPath('category_ids', [$paint->id]);
    $this->patchJson("/api/v1/brands/{$id}", ['category_ids' => []])->assertOk()->assertJsonPath('category_ids', []);
    $this->getJson('/api/v1/brands')->assertJsonPath('0.name', 'Panday Pro')->assertJsonPath('0.category_ids', []);
});

it('refuses an unknown or repeated category', function () {
    $tools = Category::factory()->create();

    $this->postJson('/api/v1/brands', ['name' => 'Panday', 'category_ids' => [999]])->assertJsonValidationErrors('category_ids.0');
    $this->postJson('/api/v1/brands', ['name' => 'Panday', 'category_ids' => [$tools->id, $tools->id]])->assertJsonValidationErrors('category_ids.0');
});

it('keeps the brand when one of its categories is deleted', function () {
    $tools = Category::factory()->create();
    $this->tibay->categories()->attach($tools);

    $this->deleteJson("/api/v1/categories/{$tools->id}")->assertNoContent();

    $this->getJson('/api/v1/brands')->assertJsonPath('0.name', 'Tibay')->assertJsonPath('0.category_ids', []);
});
