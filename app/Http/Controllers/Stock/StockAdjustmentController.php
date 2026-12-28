<?php

namespace App\Http\Controllers\Stock;

use App\Http\Controllers\Controller;
use App\Http\Requests\Stock\StoreAdjustmentRequest;
use App\Http\Resources\StockAdjustmentResource;
use App\Models\Product;
use App\Services\CurrentStore;
use App\Services\StockAdjustmentService;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

class StockAdjustmentController extends Controller
{
    public function __construct(private StockAdjustmentService $adjustments, private CurrentStore $store) {}

    public function store(StoreAdjustmentRequest $request): JsonResponse
    {
        $data = $request->validated();
        $store = $this->store->require();

        $adjustment = $this->adjustments->adjust(
            $request->user(),
            $store,
            Product::query()->findOrFail((int) $data['product_id']),
            $data['mode'],
            (float) $data['qty'],
            $data['reason'],
            $data['note'] ?? null,
        );

        Product::loadStock([$adjustment->load('product.category')->product], [$store->id]);

        return (new StockAdjustmentResource($adjustment))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }
}
