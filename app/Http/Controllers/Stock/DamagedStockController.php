<?php

namespace App\Http\Controllers\Stock;

use App\Http\Controllers\Controller;
use App\Http\Requests\Stock\DamagedStockRequest;
use App\Http\Resources\ProductResource;
use App\Models\Product;
use App\Services\StockAdjustmentService;

class DamagedStockController extends Controller
{
    public function __construct(private StockAdjustmentService $adjustments) {}

    public function restore(DamagedStockRequest $request, Product $product): ProductResource
    {
        $number = $this->adjustments->restoreDamaged($request->user(), $product, $request->validated('qty') !== null ? (float) $request->validated('qty') : null);

        return (new ProductResource($product->refresh()->load('category')))->additional(['number' => $number]);
    }

    public function writeOff(DamagedStockRequest $request, Product $product): ProductResource
    {
        $number = $this->adjustments->writeOffDamaged($request->user(), $product, $request->validated('qty') !== null ? (float) $request->validated('qty') : null);

        return (new ProductResource($product->refresh()->load('category')))->additional(['number' => $number]);
    }
}
