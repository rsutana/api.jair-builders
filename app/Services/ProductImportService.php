<?php

namespace App\Services;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Lookups\Unit;
use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class ProductImportService
{
    /**
     * @var list<string>
     */
    public const COLUMNS = ['sku', 'name', 'category', 'brand', 'unit', 'price', 'cost', 'min_price', 'reorder_level', 'max_stock', 'barcode', 'is_decimal_qty', 'opening_qty'];

    public function __construct(private ProductService $products) {}

    public function template(): string
    {
        return implode(',', self::COLUMNS)."\n"
            ."CEM-002,Portland Cement 50kg,Cement & masonry,,bag,340,290,320,30,200,,0,40\n";
    }

    /**
     * Import valid rows with their opening stock and levels in one store, skip SKUs that already exist and report row errors.
     *
     * @return array{imported: int, skipped: list<string>, errors: list<array{row: int, sku: string|null, messages: list<string>}>}
     */
    public function import(User $user, Store $store, UploadedFile $file): array
    {
        $handle = fopen($file->getRealPath(), 'r');
        $header = $handle ? fgetcsv($handle, escape: '\\') : false;
        $result = ['imported' => 0, 'skipped' => [], 'errors' => []];

        if (! $handle || $header === false) {
            $result['errors'][] = ['row' => 1, 'sku' => null, 'messages' => ['The file is empty.']];

            return $result;
        }

        $header = array_map(fn (?string $column): string => strtolower(trim((string) $column)), $header);
        $categories = $this->categoryIds();
        $brands = $this->brandIds();
        $seen = [];
        $rowNumber = 1;

        while (($values = fgetcsv($handle, escape: '\\')) !== false) {
            $rowNumber++;

            if ($values === [null] || array_filter($values, fn (?string $value): bool => trim((string) $value) !== '') === []) {
                continue;
            }

            $row = array_combine($header, array_pad(array_slice($values, 0, count($header)), count($header), null));
            $sku = strtoupper(trim((string) ($row['sku'] ?? '')));

            if ($sku !== '' && (isset($seen[$sku]) || Product::query()->where('sku', $sku)->exists())) {
                $result['skipped'][] = $sku;

                continue;
            }

            $brandName = trim((string) ($row['brand'] ?? ''));
            $data = [
                'sku' => $sku,
                'name' => trim((string) ($row['name'] ?? '')),
                'category_id' => $categories[strtolower(trim((string) ($row['category'] ?? '')))] ?? null,
                'brand_id' => $brands[Str::lower($brandName)] ?? null,
                'unit' => strtolower(trim((string) ($row['unit'] ?? ''))),
                'price' => $row['price'] ?? null,
                'average_cost' => ($row['cost'] ?? '') !== '' ? $row['cost'] : null,
                'min_price' => ($row['min_price'] ?? '') !== '' ? $row['min_price'] : null,
                'reorder_level' => ($row['reorder_level'] ?? '') !== '' ? $row['reorder_level'] : 0,
                'max_stock' => ($row['max_stock'] ?? '') !== '' ? $row['max_stock'] : 0,
                'barcode' => ($row['barcode'] ?? '') !== '' ? trim((string) $row['barcode']) : null,
                'is_decimal_qty' => in_array(strtolower(trim((string) ($row['is_decimal_qty'] ?? '0'))), ['1', 'yes', 'true'], true),
                'opening_qty' => ($row['opening_qty'] ?? '') !== '' ? $row['opening_qty'] : 0,
            ];

            $validator = Validator::make($data, [
                'sku' => ['required', 'string', 'max:40', 'regex:/^[A-Z0-9-]+$/'],
                'name' => ['required', 'string', 'max:160'],
                'category_id' => ['required'],
                'brand_id' => $brandName !== '' ? ['required'] : ['nullable'],
                'unit' => ['required', Unit::rule()],
                'price' => ['required', 'numeric', 'gt:0'],
                'average_cost' => ['nullable', 'numeric', 'gte:0'],
                'min_price' => ['nullable', 'numeric', 'gt:0', 'lte:price'],
                'reorder_level' => ['numeric', 'gte:0'],
                'max_stock' => ['numeric', 'gte:0'],
                'barcode' => ['nullable', 'string', 'max:64', 'unique:products,barcode'],
                'opening_qty' => ['numeric', 'gte:0'],
            ], [
                'category_id.required' => 'Unknown category.',
                'brand_id.required' => 'Unknown brand. Add it in Users & settings → Brands first.',
            ]);

            if ($validator->fails()) {
                $result['errors'][] = ['row' => $rowNumber, 'sku' => $sku ?: null, 'messages' => array_values($validator->errors()->all())];

                continue;
            }

            $stockColumns = array_flip(['opening_qty', 'reorder_level', 'max_stock']);
            $valid = $validator->validated();
            $this->products->create($user, [
                ...array_diff_key($valid, $stockColumns),
                'is_decimal_qty' => $data['is_decimal_qty'],
                'stocks' => [['store_id' => $store->id, ...array_intersect_key($valid, $stockColumns)]],
            ]);
            $seen[$sku] = true;
            $result['imported']++;
        }

        fclose($handle);

        return $result;
    }

    /**
     * Category ids by lowercase name and by slug. A name wins over another category's slug, which
     * stays the same when a category is renamed.
     *
     * @return array<array-key, int>
     */
    private function categoryIds(): array
    {
        $categories = Category::query()->get();

        return $categories->mapWithKeys(fn (Category $category): array => [strtolower($category->name) => $category->id])->all()
            + $categories->pluck('id', 'slug')->all();
    }

    /**
     * Brand ids by lowercase name.
     *
     * @return array<array-key, int>
     */
    private function brandIds(): array
    {
        return Brand::query()->get()->mapWithKeys(fn (Brand $brand): array => [Str::lower($brand->name) => $brand->id])->all();
    }
}
