<?php

namespace App\Http\Controllers\Catalog;

use App\Http\Controllers\Controller;
use App\Http\Requests\Product\SimilarProductRequest;
use App\Http\Resources\ProductResource;
use App\Models\Product;
use App\Services\CurrentStore;
use App\Services\ProductSearch;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Products that look like the one being added, inactive ones included, so nobody adds it twice.
 */
class SimilarProductController extends Controller
{
    public function __invoke(SimilarProductRequest $request, ProductSearch $search, CurrentStore $store): AnonymousResourceCollection
    {
        $ids = $search->similar($request->validated('sku'), $request->validated('name'), $request->validated('barcode'));
        $products = Product::query()
            ->withStockIn($store->ids())
            ->with(['category', 'brand', 'stocks.store'])
            ->whereIn('products.id', $ids)
            ->get()
            ->sortBy(fn (Product $product): int|false => array_search($product->id, $ids, true))
            ->values();

        return ProductResource::collection($products);
    }
}
