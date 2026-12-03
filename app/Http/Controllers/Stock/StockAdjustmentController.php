<?php

namespace App\Http\Controllers\Stock;

use App\Enums\AdjustmentMode;
use App\Enums\AdjustmentReason;
use App\Http\Controllers\Controller;
use App\Http\Requests\Stock\StoreAdjustmentRequest;
use App\Http\Resources\StockAdjustmentResource;
use App\Models\Product;
use App\Services\StockAdjustmentService;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

class StockAdjustmentController extends Controller
{
    public function __construct(private StockAdjustmentService $adjustments) {}

    public function store(StoreAdjustmentRequest $request): JsonResponse
    {
        $data = $request->validated();

        $adjustment = $this->adjustments->adjust(
            $request->user(),
            Product::query()->findOrFail((int) $data['product_id']),
            AdjustmentMode::from($data['mode']),
            (float) $data['qty'],
            AdjustmentReason::from($data['reason']),
            $data['note'] ?? null,
        );

        return (new StockAdjustmentResource($adjustment->load('product.category')))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }
}
