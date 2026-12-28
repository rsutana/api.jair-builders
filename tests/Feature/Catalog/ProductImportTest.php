<?php

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Http\UploadedFile;

it('imports valid rows, skips duplicates and reports row errors', function () {
    actingAsOwner();
    Category::factory()->create(['name' => 'Fasteners', 'slug' => 'fasteners']);
    Product::factory()->create(['sku' => 'NL-003']);

    $csv = "sku,name,category,unit,price,cost,min_price,reorder_level,max_stock,barcode,is_decimal_qty,opening_qty\n"
        ."SCR-010,Wood Screw 3 in,Fasteners,box,70,52,,10,100,,0,40\n"
        ."NL-003,Common Nail,fasteners,kilo,85,68,,20,200,,1,0\n"
        ."BAD-1,,Nowhere,bucket,-1,,,,,,,\n";

    $this->postJson('/api/v1/products/import', ['file' => UploadedFile::fake()->createWithContent('products.csv', $csv)])
        ->assertOk()
        ->assertJsonPath('imported', 1)
        ->assertJsonPath('skipped', ['NL-003'])
        ->assertJsonPath('errors.0.row', 4)
        ->assertJsonCount(4, 'errors.0.messages');

    expect(stockOf(Product::query()->where('sku', 'SCR-010')->sole())->qty_on_hand)->toEqual('40.000');
});

it('serves a template and is owner-only', function () {
    actingAsOwner();
    $this->get('/api/v1/products/import/template')->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');

    actingAsClerk();
    $this->get('/api/v1/products/import/template')->assertForbidden();
});

it('matches the optional brand column by name and reports unknown brands', function () {
    actingAsOwner();
    Category::factory()->create(['name' => 'Cement', 'slug' => 'cement']);
    $tibay = Brand::factory()->create(['name' => 'Tibay']);

    $csv = "sku,name,category,brand,unit,price\n"
        ."A-1,With brand,Cement, TIBAY ,bag,10\n"
        ."A-2,No brand,Cement,,bag,10\n"
        ."A-3,Typo,Cement,Tibayy,bag,10\n";

    $this->postJson('/api/v1/products/import', ['file' => UploadedFile::fake()->createWithContent('products.csv', $csv)])
        ->assertOk()
        ->assertJsonPath('imported', 2)
        ->assertJsonPath('errors.0.sku', 'A-3')
        ->assertJsonPath('errors.0.messages', ['Unknown brand. Add it in Users & settings → Brands first.']);

    expect(Product::query()->orderBy('sku')->pluck('brand_id', 'sku')->all())->toBe(['A-1' => $tibay->id, 'A-2' => null])
        ->and(Brand::query()->count())->toBe(1);
});
