<?php

namespace App\Http\Controllers\Catalog;

use App\Http\Controllers\Controller;
use App\Http\Requests\Product\UpdatePriceRequest;
use App\Http\Resources\ProductResource;
use App\Models\Product;
use App\Services\CurrentStore;
use App\Services\ProductService;

class ProductPriceController extends Controller
{
    public function __construct(private ProductService $products) {}

    public function store(UpdatePriceRequest $request, Product $product, CurrentStore $store): ProductResource
    {
        $change = $this->products->changePrice(
            $request->user(),
            $product,
            (float) $request->validated('price'),
            $request->validated('min_price') !== null ? (float) $request->validated('min_price') : null,
        );

        Product::loadStock([$product], $store->ids());
        $product->load(['category', 'brand', 'preferredSupplier', 'priceChanges' => fn ($query) => $query->with(['user', 'store'])->latest('id')->limit(10)]);

        return (new ProductResource($product))->additional(['number' => $change->number]);
    }
}
