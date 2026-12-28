<?php

namespace App\Http\Controllers\Catalog;

use App\Data\ProductMatches;
use App\Http\Controllers\Controller;
use App\Http\Requests\Product\IndexProductRequest;
use App\Http\Requests\Product\StoreProductRequest;
use App\Http\Requests\Product\UpdateProductRequest;
use App\Http\Resources\ProductCounterResource;
use App\Http\Resources\ProductListResource;
use App\Http\Resources\ProductOptionResource;
use App\Http\Resources\ProductResource;
use App\Http\Resources\ProductStockResource;
use App\Models\Product;
use App\Services\CurrentStore;
use App\Services\ProductSearch;
use App\Services\ProductService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\Json\JsonResource;
use Symfony\Component\HttpFoundation\Response;

class ProductController extends Controller
{
    /**
     * `stocks` for the breakdown per store.
     *
     * @var list<string>
     */
    private const DETAILS = ['category', 'brand', 'preferredSupplier', 'stocks.store'];

    /**
     * The row of each `view` with the relations it reads.
     *
     * @var array<string, array{class-string<JsonResource>, list<string>}>
     */
    private const VIEWS = [
        'table' => [ProductListResource::class, ['category:id,name', 'brand:id,name']],
        'stock' => [ProductStockResource::class, ['stocks.store']],
        'option' => [ProductOptionResource::class, ['category:id,name,icon', 'brand:id,name']],
        'pos' => [ProductCounterResource::class, ['category:id,name,icon', 'brand:id,name', 'stocks.store']],
    ];

    public function __construct(private ProductService $products, private ProductSearch $search, private CurrentStore $store) {}

    public function index(IndexProductRequest $request): AnonymousResourceCollection
    {
        $storeIds = $this->store->ids();
        $isActive = $request->has('is_active') || ! $request->user()->can('manage-products') ? $request->boolean('is_active', true) : null;
        $search = trim((string) $request->validated('search'));
        $matches = $search === '' ? null : $this->search->find($search, activeOnly: $isActive === true);
        $base = Product::query()
            ->withStockIn($storeIds)
            ->when($matches, fn (Builder $query, ProductMatches $found) => $query->whereIn('products.id', $found->ids))
            ->when($request->validated('category_id'), fn (Builder $query, int|string $id) => $query->where('category_id', $id))
            ->when($request->validated('brand_id'), fn (Builder $query, int|string $id) => $query->where('brand_id', $id))
            ->when($request->validated('supplier_id'), fn (Builder $query, int|string $id) => $query->where('preferred_supplier_id', $id))
            ->when($isActive !== null, fn (Builder $query) => $query->where('is_active', $isActive));

        $filter = $request->validated('filter') ?? 'all';
        [$resource, $relations] = self::VIEWS[$request->view()];
        // Only the two tables show the counts; a search preview and the counter don't wait for them.
        $counts = in_array($request->view(), ['table', 'stock'], true) ? $this->counts($base) : null;

        $products = (clone $base)
            ->tap(fn (Builder $query) => match ($filter) {
                'low' => $query->lowStock(),
                'out' => $query->outOfStock(),
                'nocost' => $query->withoutCost(),
                'damaged' => $query->damaged(),
                default => $query,
            })
            ->with($relations)
            ->when(
                $matches !== null && $request->validated('sort') === 'relevance',
                fn (Builder $query) => $query->byRelevance($matches),
                fn (Builder $query) => $query->sorted($request->sortColumn(), $request->validated('direction') ?? 'asc'),
            )
            ->paginate((int) ($request->validated('per_page') ?? 50), total: $counts[$filter] ?? null)
            ->withQueryString();

        return $resource::collection($products)->additional(['meta' => [
            'is_close_match' => $matches !== null && $matches->isClose,
            ...($counts !== null ? ['counts' => $counts] : []),
            ...($request->view() === 'stock' ? ['stock_value' => $request->user()->can('view-cost') ? $this->stockValue($storeIds) : null] : []),
        ]]);
    }

    public function show(Request $request, Product $product): ProductResource
    {
        abort_unless($request->user()->can('manage-products') || $request->user()->can('use-pos'), 403);

        $this->loadDetail($product);

        if ($request->user()->can('manage-products')) {
            $this->loadPriceHistory($product);
        }

        return new ProductResource($product);
    }

    public function store(StoreProductRequest $request): JsonResponse
    {
        $product = $this->products->create($request->user(), $request->productData());

        return (new ProductResource($this->loadDetail($product)))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    public function update(UpdateProductRequest $request, Product $product): ProductResource
    {
        $this->products->update($request->user(), $product, $request->productData());

        return new ProductResource($this->loadPriceHistory($this->loadDetail($product)));
    }

    private function loadDetail(Product $product): Product
    {
        Product::loadStock([$product->load(self::DETAILS)], $this->store->ids());

        return $product;
    }

    private function loadPriceHistory(Product $product): Product
    {
        return $product->load(['priceChanges' => fn ($query) => $query->with(['user', 'store'])->latest('id')->limit(10)]);
    }

    /**
     * How many products each stock level filter would show, in one query.
     *
     * @param  Builder<Product>  $base
     * @return array{all: int, low: int, out: int, nocost: int, damaged: int}
     */
    private function counts(Builder $base): array
    {
        $sums = array_map(
            fn (string $level, string $sql): string => "SUM(CASE WHEN {$sql} THEN 1 ELSE 0 END) as {$level}_count",
            array_keys(Product::LEVEL_SQL),
            Product::LEVEL_SQL,
        );
        $row = (clone $base)->toBase()->select([])->selectRaw('COUNT(*) as all_count, '.implode(', ', $sums))->first();

        return [
            'all' => (int) $row?->all_count,
            'low' => (int) $row?->low_count,
            'out' => (int) $row?->out_count,
            'nocost' => (int) $row?->nocost_count,
            'damaged' => (int) $row?->damaged_count,
        ];
    }

    /**
     * Of everything on sale in these stores, whatever the list is filtered by.
     *
     * @param  list<int>  $storeIds
     */
    private function stockValue(array $storeIds): float
    {
        $value = Product::query()->withStockIn($storeIds)->where('is_active', true)
            ->toBase()->select([])->selectRaw('SUM('.Product::STOCK_VALUE_SQL.') as value')->value('value');

        return round((float) $value, 2);
    }
}
