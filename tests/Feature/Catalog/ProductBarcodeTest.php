<?php

use App\Models\Category;
use App\Models\Product;
use App\Services\BarcodeService;
use Illuminate\Http\UploadedFile;

beforeEach(function () {
    $this->category = Category::factory()->create(['name' => 'Fasteners', 'slug' => 'fasteners']);
});

function newProductPayload(array $overrides = []): array
{
    return [
        'sku' => 'NL-003', 'name' => 'Common Nail 3 in', 'category_id' => test()->category->id, 'unit' => 'kilo',
        'price' => 85, ...$overrides,
    ];
}

it('generates an in-store EAN-13 when the barcode is left blank', function (?string $blank) {
    actingAsOwner();

    $code = $this->postJson('/api/v1/products', newProductPayload(['barcode' => $blank]))
        ->assertCreated()
        ->json('barcode');

    expect($code)->toStartWith('2')
        ->and(BarcodeService::isEan13($code))->toBeTrue()
        ->and(Product::query()->sole()->barcode)->toBe($code);
})->with([null, '']);

it('keeps the maker barcode when one is scanned in', function () {
    actingAsOwner();

    $this->postJson('/api/v1/products', newProductPayload(['barcode' => '4800016644283']))
        ->assertCreated()
        ->assertJsonPath('barcode', '4800016644283');
});

it('gives every new product a different barcode', function () {
    actingAsOwner();

    $first = $this->postJson('/api/v1/products', newProductPayload())->json('barcode');
    $second = $this->postJson('/api/v1/products', newProductPayload(['sku' => 'NL-004']))->json('barcode');

    expect($first)->not->toBe($second);
});

it('finds the product by its generated barcode', function () {
    actingAsOwner();
    $code = $this->postJson('/api/v1/products', newProductPayload())->json('barcode');

    actingAsClerk();
    $this->getJson('/api/v1/products?search='.$code)
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.sku', 'NL-003');
});

it('generates barcodes for imported rows without one', function () {
    actingAsOwner();
    $csv = "sku,name,category,unit,price,cost,min_price,reorder_level,max_stock,barcode,is_decimal_qty,opening_qty\n"
        ."SCR-010,Wood Screw 3 in,Fasteners,box,70,52,,10,100,,0,0\n"
        ."SCR-011,Wood Screw 4 in,Fasteners,box,80,60,,10,100,4800016644283,0,0\n";

    $this->postJson('/api/v1/products/import', ['file' => UploadedFile::fake()->createWithContent('products.csv', $csv)])
        ->assertOk()
        ->assertJsonPath('imported', 2);

    expect(BarcodeService::isEan13(Product::query()->where('sku', 'SCR-010')->value('barcode')))->toBeTrue()
        ->and(Product::query()->where('sku', 'SCR-010')->value('barcode'))->toStartWith('2')
        ->and(Product::query()->where('sku', 'SCR-011')->value('barcode'))->toBe('4800016644283');
});

it('backfills products without a barcode and is safe to re-run', function () {
    $missing = Product::factory()->for($this->category)->count(2)->create(['barcode' => null]);
    Product::factory()->for($this->category)->create(['barcode' => '4800016644283']);

    $this->artisan('products:assign-barcodes')->expectsOutput('Assigned 2 barcode(s).')->assertSuccessful();
    $this->artisan('products:assign-barcodes')->expectsOutput('Assigned 0 barcode(s).')->assertSuccessful();

    $missing->each(fn (Product $product) => expect(BarcodeService::isEan13($product->refresh()->barcode))->toBeTrue());
    expect(Product::query()->where('barcode', '4800016644283')->count())->toBe(1);
});
