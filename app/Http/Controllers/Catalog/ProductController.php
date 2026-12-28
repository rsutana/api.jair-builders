<?php

namespace App\Http\Controllers\Catalog;

use App\Data\ProductMatches;
use App\Http\Controllers\Controller;
use App\Http\Requests\Product\IndexProductRequest;
use App\Http\Requests\Product\StoreProductRequest;
use App\Http\Requests\Product\UpdateProductRequest;
use App\Http\Resources\ProductResource;
use App\Models\Product;
use App\Services\CurrentStore;
use App\Services\ProductSearch;
use App\Services\ProductService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\Response;

class ProductController extends Controller
{
    /**
     * `stocks` for the breakdown per store.
     *
     * @var list<string>
     */
    private const DETAILS = ['category', 'brand', 'preferredSupplier', 'stocks.store'];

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

        $filtered = (clone $base)->tap(fn (Builder $query) => match ($request->validated('filter')) {
            'low' => $query->lowStock(),
            'out' => $query->outOfStock(),
            'nocost' => $query->withoutCost(),
            'damaged' => $query->where('qty_damaged', '>', 0),
            default => $query,
        });

        $products = $filtered
            ->with(self::DETAILS)
            ->when(
                $matches !== null && $request->validated('sort') === 'relevance',
                fn (Builder $query) => $query->byRelevance($matches),
                fn (Builder $query) => $query->sorted($request->sortColumn(), $request->validated('direction') ?? 'asc'),
            )
            ->paginate((int) ($request->validated('per_page') ?? 50))
            ->withQueryString();

        return ProductResource::collection($products)->additional(['meta' => [
            'counts' => [
                'all' => (clone $base)->count(),
                'low' => (clone $base)->lowStock()->count(),
                'out' => (clone $base)->outOfStock()->count(),
                'nocost' => (clone $base)->withoutCost()->count(),
                'damaged' => (clone $base)->where('qty_damaged', '>', 0)->count(),
            ],
            'is_close_match' => $matches !== null && $matches->isClose,
            'stock_value' => $request->user()->can('view-cost')
                ? round((float) Product::query()->withStockIn($storeIds)->where('is_active', true)->select([])->selectRaw('COALESCE(SUM('.Product::STOCK_VALUE_SQL.'), 0) as value')->value('value'), 2)
                : null,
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
}
