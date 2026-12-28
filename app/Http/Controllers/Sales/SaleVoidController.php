<?php

namespace App\Http\Controllers\Sales;

use App\Http\Controllers\Controller;
use App\Http\Requests\Sale\VoidSaleRequest;
use App\Http\Resources\SaleResource;
use App\Models\Sale;
use App\Services\SaleService;

class SaleVoidController extends Controller
{
    public function __construct(private SaleService $sales) {}

    public function __invoke(VoidSaleRequest $request, Sale $sale): SaleResource
    {
        $sale = $this->sales->void($request->user(), $sale, $request->validated('reason'), $request->validated('authorization_ids') ?? []);

        return (new SaleResource($sale->load(['customer', 'cashier', 'store', 'voider', 'lines.product'])->loadCount('returns')))
            ->additional(['number' => $sale->void_number]);
    }
}
