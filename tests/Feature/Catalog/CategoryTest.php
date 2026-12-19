<?php

use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Http\UploadedFile;

beforeEach(function () {
    seedStore();
    $this->paint = Category::factory()->create(['name' => 'Paint', 'slug' => 'paint', 'sort_order' => 6]);
    actingAsOwner();
});

it('lists categories in display order with their icon and product count', function () {
    Category::factory()->create(['name' => 'Cement', 'slug' => 'cement', 'icon' => 'i-lucide-brick-wall', 'sort_order' => 1]);
    Product::factory()->count(2)->for($this->paint)->create();

    $this->getJson('/api/v1/categories')
        ->assertOk()
        ->assertJsonPath('0.name', 'Cement')
        ->assertJsonPath('0.icon', 'i-lucide-brick-wall')
        ->assertJsonPath('0.product_count', 0)
        ->assertJsonPath('1.name', 'Paint')
        ->assertJsonPath('1.sort_order', 6)
        ->assertJsonPath('1.product_count', 2);
});

it('creates a category last in the list when no order is given', function () {
    $this->postJson('/api/v1/categories', ['name' => 'Safety gear', 'icon' => 'i-lucide-hard-hat', 'sort_order' => null])
        ->assertCreated()
        ->assertJsonPath('slug', 'safety-gear')
        ->assertJsonPath('icon', 'i-lucide-hard-hat')
        ->assertJsonPath('sort_order', 7);

    expect(AuditLog::query()->where('action', 'category.created')->count())->toBe(1);
});

it('numbers the slug when another category already has it', function () {
    $this->postJson('/api/v1/categories', ['name' => 'Paint!'])->assertCreated()->assertJsonPath('slug', 'paint-2');
    $this->postJson('/api/v1/categories', ['name' => 'Paint?'])->assertCreated()->assertJsonPath('slug', 'paint-3');
});

it('refuses bad input', function (array $input, string $field) {
    $this->postJson('/api/v1/categories', $input)->assertUnprocessable()->assertJsonValidationErrors($field);
})->with([
    'no name' => [['icon' => 'i-lucide-tag'], 'name'],
    'name already used' => [['name' => 'Paint'], 'name'],
    'not an icon name' => [['name' => 'Tiles', 'icon' => '<svg>'], 'icon'],
    'negative order' => [['name' => 'Tiles', 'sort_order' => -1], 'sort_order'],
]);

it('renames, reorders and changes the icon but keeps the slug', function () {
    $this->patchJson("/api/v1/categories/{$this->paint->id}", ['name' => 'Paint and coatings', 'icon' => 'i-lucide-paint-bucket', 'sort_order' => 2])
        ->assertOk()
        ->assertJsonPath('name', 'Paint and coatings')
        ->assertJsonPath('slug', 'paint')
        ->assertJsonPath('icon', 'i-lucide-paint-bucket')
        ->assertJsonPath('sort_order', 2);

    expect(AuditLog::query()->where('action', 'category.updated')->sole()->old_values)->toMatchArray(['name' => 'Paint', 'sort_order' => 6]);
});

it('accepts an unchanged name, clears the icon and moves a blank order last', function () {
    $this->paint->update(['icon' => 'i-lucide-paint-roller', 'sort_order' => 1]);
    Category::factory()->create(['sort_order' => 4]);

    $this->patchJson("/api/v1/categories/{$this->paint->id}", ['name' => 'Paint', 'icon' => null, 'sort_order' => null])
        ->assertOk()
        ->assertJsonPath('icon', null)
        ->assertJsonPath('sort_order', 5);
});

it('refuses to rename to a name another category has', function () {
    $tools = Category::factory()->create(['name' => 'Tools', 'slug' => 'tools']);

    $this->patchJson("/api/v1/categories/{$tools->id}", ['name' => 'Paint'])->assertUnprocessable()->assertJsonValidationErrors('name');
});

it('deletes an empty category', function () {
    $this->deleteJson("/api/v1/categories/{$this->paint->id}")->assertNoContent();

    $this->assertModelMissing($this->paint);
    expect(AuditLog::query()->where('action', 'category.deleted')->sole()->old_values)->toMatchArray(['name' => 'Paint']);
});

it('refuses to delete a category that still has products, even inactive ones', function () {
    Product::factory()->for($this->paint)->create(['is_active' => false]);

    $this->deleteJson("/api/v1/categories/{$this->paint->id}")
        ->assertUnprocessable()
        ->assertJsonPath('message', '1 product still uses “Paint”. Move it to another category first.');

    $this->assertModelExists($this->paint);
});

it('lets clerks read categories but not change them', function () {
    actingAsClerk();

    $this->getJson('/api/v1/categories')->assertOk()->assertJsonPath('0.name', 'Paint');
    $this->postJson('/api/v1/categories', ['name' => 'Tiles'])->assertForbidden();
    $this->patchJson("/api/v1/categories/{$this->paint->id}", ['name' => 'Tiles'])->assertForbidden();
    $this->deleteJson("/api/v1/categories/{$this->paint->id}")->assertForbidden();
});

it('imports by category name first when a renamed category still has that slug', function () {
    $renamed = Category::factory()->create(['name' => 'Tiles', 'slug' => 'tiles']);
    $renamed->update(['name' => 'Flooring']);
    $this->paint->update(['name' => 'Tiles']);

    $csv = "sku,name,category,unit,price\nA-1,By name,Tiles,piece,10\nA-2,By slug,paint,piece,10\n";
    $this->postJson('/api/v1/products/import', ['file' => UploadedFile::fake()->createWithContent('products.csv', $csv)])
        ->assertOk()
        ->assertJsonPath('imported', 2);

    expect(Product::query()->whereIn('sku', ['A-1', 'A-2'])->pluck('category_id')->all())->toBe([$this->paint->id, $this->paint->id]);
});
