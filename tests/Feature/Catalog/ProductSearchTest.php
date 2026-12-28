<?php

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;

beforeEach(function () {
    $this->category = Category::factory()->create();
    $this->add = fn (string $sku, string $name, ?string $barcode = null, ?string $brand = null, bool $isActive = true): Product => Product::factory()->for($this->category)->create([
        'sku' => $sku, 'name' => $name, 'barcode' => $barcode, 'is_active' => $isActive,
        'brand_id' => $brand ? Brand::query()->firstOrCreate(['name' => $brand])->id : null,
    ]);
    $this->skus = fn (string $search, string $more = ''): array => $this->getJson('/api/v1/products?search='.urlencode($search).$more)->assertOk()->json('data.*.sku');
});

describe('matching', function () {
    beforeEach(function () {
        actingAsOwner();
        ($this->add)('CEM-001', 'Portland Cement 40kg', '4800235220558', 'Republic');
        ($this->add)('PLY-014', 'Marine Plywood ¼ in', '4806605634727');
        ($this->add)('PVC-012', 'PVC Pipe ½ in × 3m', '2000000000121', 'Atlanta');
        ($this->add)('RB-010', 'Deformed Bar 10mm × 6m');
        ($this->add)('RB-012', 'Deformed Bar 12mm × 6m');
        ($this->add)('PNT-005', 'Latex Paint White 4L', null, 'Boysén');
    });

    // The same cases are in `test/search.spec.ts` of the web app.
    it('finds what is typed, in any order and inside words', function (string $search, array $skus) {
        expect(($this->skus)($search))->toBe($skus);
        $this->getJson('/api/v1/products?search='.urlencode($search))->assertJsonPath('meta.is_close_match', false);
    })->with([
        'any order' => ['cement port', ['CEM-001']],
        'inside a word' => ['ment tland', ['CEM-001']],
        'words of different fields' => ['republic 40kg cem-0', ['CEM-001']],
        'accents' => ['BOYSEN', ['PNT-005']],
        'fraction' => ['1/2', ['PVC-012']],
        'times sign' => ['10mm x 6m', ['RB-010']],
        'sku without dashes' => ['cem001', ['CEM-001']],
        'start of a barcode' => ['480023', ['CEM-001']],
        'whole barcode' => ['2000000000121', ['PVC-012']],
    ]);

    it('falls back to the closest spelling', function (string $search, array $skus) {
        expect(($this->skus)($search))->toBe($skus);
        $this->getJson('/api/v1/products?search='.urlencode($search))->assertJsonPath('meta.is_close_match', true);
    })->with([
        'missing letter' => ['plywod', ['PLY-014']],
        'wrong letter' => ['sement', ['CEM-001']],
        'swapped letters' => ['pian', ['PNT-005']],
        'brand' => ['boysn paint', ['PNT-005']],
        'unfinished word' => ['deforned', ['RB-010', 'RB-012']],
        'beside a size' => ['defromed 12mm', ['RB-012']],
    ]);

    it('finds nothing rather than guess', function (string $search) {
        $this->getJson('/api/v1/products?search='.urlencode($search))->assertOk()->assertJsonCount(0, 'data')->assertJsonPath('meta.is_close_match', false);
    })->with([
        'another size' => '14mm',
        'another sku' => 'RB-011',
        'another barcode' => '4800235220559',
        'short barcode part' => '55 2205',
        'short word' => 'pvd',
        'one word that is nowhere' => 'cement hammer',
        'sql wildcard' => '%',
    ]);
});

it('leaves close spellings out while something matches as typed', function () {
    actingAsOwner();
    ($this->add)('A', 'Hammer');
    ($this->add)('B', 'Hamer brush');

    expect(($this->skus)('hamer'))->toBe(['B']);
});

it('puts the best match first when asked, and otherwise keeps the order of the list', function () {
    actingAsOwner();
    ($this->add)('X-1', 'Asphalt nailer');
    ($this->add)('X-2', 'Common nail');
    ($this->add)('X-3', 'Nail puller');
    ($this->add)('NAIL', 'Zinc spike');
    ($this->add)('X-4', 'Thumbnail tack');

    expect(($this->skus)('nail', '&sort=relevance'))->toBe(['NAIL', 'X-3', 'X-1', 'X-2', 'X-4'])
        ->and(($this->skus)('nail'))->toBe(['X-1', 'X-2', 'X-3', 'X-4', 'NAIL'])
        ->and(($this->skus)('', '&sort=relevance'))->toHaveCount(5)
        ->and(($this->skus)('nail', '&sort=relevance&per_page=2&page=2'))->toBe(['X-1', 'X-2']);
});

it('keeps the other filters', function () {
    actingAsOwner();
    ($this->add)('A', 'Paint roller', null, 'Boysen');
    $other = ($this->add)('B', 'Paint brush', null, 'Agos');

    expect(($this->skus)('paint', "&brand_id={$other->brand_id}"))->toBe(['B']);
});

it('ignores inactive products a clerk cannot see, also when looking for close spellings', function () {
    ($this->add)('OLD', 'Hamer', isActive: false);
    ($this->add)('NEW', 'Hammer');

    actingAsClerk();
    expect(($this->skus)('hamer', '&sort=relevance'))->toBe(['NEW']);

    actingAsOwner();
    expect(($this->skus)('hamer'))->toBe(['OLD']);
});

it('shows products like the one being added', function (array $typed, array $skus) {
    actingAsOwner();
    ($this->add)('CEM-001', 'Portland Cement 40kg', '4800235220558');
    ($this->add)('CEM-002', 'White Cement 40kg');
    ($this->add)('OLD-1', 'Trowel', isActive: false);

    expect($this->getJson('/api/v1/products/similar?'.http_build_query($typed))->assertOk()->json('*.sku'))->toBe($skus);
})->with([
    'same sku' => [['sku' => 'cem 001'], ['CEM-001']],
    'same barcode' => [['barcode' => '4800235220558'], ['CEM-001']],
    'name in another order' => [['name' => 'cement portland'], ['CEM-001']],
    'misspelled name' => [['name' => 'Portlnd Cement'], ['CEM-001']],
    'same code first' => [['sku' => 'CEM-002', 'name' => 'Cement 40 kg'], ['CEM-002', 'CEM-001']],
    'another size' => [['name' => 'Portland Cement 50kg'], []],
    'one word in longer names' => [['name' => 'Cement'], []],
    'one word, inactive' => [['name' => 'Trowl'], ['OLD-1']],
    'nothing typed' => [[], []],
]);

it('shows at most five products like it, and only to those who manage products', function () {
    foreach (range(1, 7) as $number) {
        ($this->add)("N-{$number}", "Common Nail {$number} in");
    }

    actingAsOwner();
    $this->getJson('/api/v1/products/similar?name=common+nail')->assertOk()->assertJsonCount(5);

    actingAsClerk();
    $this->getJson('/api/v1/products/similar?name=common+nail')->assertForbidden();
});
