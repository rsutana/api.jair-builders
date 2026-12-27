<?php

namespace App\Http\Controllers\Catalog;

use App\Http\Controllers\Controller;
use App\Http\Requests\Product\IndexProductRequest;
use App\Http\Requests\Product\StoreProductRequest;
use App\Http\Requests\Product\UpdateProductRequest;
use App\Http\Resources\ProductResource;
use App\Models\Product;
use App\Services\ProductService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\Response;

class ProductController extends Controller
{
    public function __construct(private ProductService $products) {}

    public function index(IndexProductRequest $request): AnonymousResourceCollection
    {
        $base = Product::query()
            ->search($request->validated('search'))
            ->when($request->validated('category_id'), fn (Builder $query, int|string $id) => $query->where('category_id', $id))
            ->when($request->validated('brand_id'), fn (Builder $query, int|string $id) => $query->where('brand_id', $id))
            ->when($request->validated('supplier_id'), fn (Builder $query, int|string $id) => $query->where('preferred_supplier_id', $id))
            ->when($request->has('is_active') || ! $request->user()->can('manage-products'), fn (Builder $query) => $query->where('is_active', $request->has('is_active') ? $request->boolean('is_active') : true));

        $filtered = (clone $base)->tap(fn (Builder $query) => match ($request->validated('filter')) {
            'low' => $query->lowStock(),
            'out' => $query->outOfStock(),
            'nocost' => $query->withoutCost(),
            'damaged' => $query->where('qty_damaged', '>', 0),
            default => $query,
        });

        $products = $filtered
            ->with(['category', 'brand', 'preferredSupplier'])
            ->sorted($request->validated('sort') ?? 'name', $request->validated('direction') ?? 'asc')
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
            'stock_value' => $request->user()->can('view-cost')
                ? round((float) Product::query()->where('is_active', true)->selectRaw('COALESCE(SUM('.Product::STOCK_VALUE_SQL.'), 0) as value')->value('value'), 2)
                : null,
        ]]);
    }

    public function show(Request $request, Product $product): ProductResource
    {
        abort_unless($request->user()->can('manage-products') || $request->user()->can('use-pos'), 403);

        $product->load(['category', 'brand', 'preferredSupplier']);

        if ($request->user()->can('manage-products')) {
            $this->loadPriceHistory($product);
        }

        return new ProductResource($product);
    }

    public function store(StoreProductRequest $request): JsonResponse
    {
        $product = $this->products->create($request->user(), $request->productData());

        return (new ProductResource($product->load(['category', 'brand', 'preferredSupplier'])))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    public function update(UpdateProductRequest $request, Product $product): ProductResource
    {
        $this->products->update($request->user(), $product, $request->validated());

        return new ProductResource($this->loadPriceHistory($product->load(['category', 'brand', 'preferredSupplier'])));
    }

    private function loadPriceHistory(Product $product): Product
    {
        return $product->load(['priceChanges' => fn ($query) => $query->with('user')->latest('id')->limit(10)]);
    }
}
