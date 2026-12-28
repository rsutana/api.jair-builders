<?php

namespace App\Http\Controllers\Stock;

use App\Http\Controllers\Controller;
use App\Http\Requests\Stock\DamagedStockRequest;
use App\Http\Resources\ProductResource;
use App\Models\Product;
use App\Models\Store;
use App\Services\CurrentStore;
use App\Services\StockAdjustmentService;

class DamagedStockController extends Controller
{
    public function __construct(private StockAdjustmentService $adjustments, private CurrentStore $store) {}

    public function restore(DamagedStockRequest $request, Product $product): ProductResource
    {
        $store = $this->store->require();
        $number = $this->adjustments->restoreDamaged($request->user(), $store, $product, $request->validated('qty') !== null ? (float) $request->validated('qty') : null);

        return $this->answer($product, $store)->additional(['number' => $number]);
    }

    public function writeOff(DamagedStockRequest $request, Product $product): ProductResource
    {
        $store = $this->store->require();
        $number = $this->adjustments->writeOffDamaged($request->user(), $store, $product, $request->validated('qty') !== null ? (float) $request->validated('qty') : null);

        return $this->answer($product, $store)->additional(['number' => $number]);
    }

    private function answer(Product $product, Store $store): ProductResource
    {
        Product::loadStock([$product->load('category')], [$store->id]);

        return new ProductResource($product);
    }
}
