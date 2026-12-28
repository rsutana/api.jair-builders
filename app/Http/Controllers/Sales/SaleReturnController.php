<?php

namespace App\Http\Controllers\Sales;

use App\Data\RequiredAuthorization;
use App\Http\Controllers\Controller;
use App\Http\Requests\Sale\StoreReturnRequest;
use App\Http\Resources\SaleResource;
use App\Http\Resources\SaleReturnResource;
use App\Models\Sale;
use App\Services\ReturnService;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

class SaleReturnController extends Controller
{
    public function __construct(private ReturnService $returns) {}

    /**
     * With `preview: true` nothing is posted: the answer is the refund amount and the overrides needed.
     */
    public function store(StoreReturnRequest $request, Sale $sale): JsonResponse
    {
        if ($request->boolean('preview')) {
            $priced = $this->returns->price($sale, $request->returnLines());
            $required = $this->returns->requirements($sale, $priced['total']);

            return response()->json([
                'refund_total' => $priced['total'],
                'items' => $priced['items'],
                'required_authorizations' => array_map(fn (RequiredAuthorization $need): array => $need->toArray(), $required),
                'needs_pin' => $required !== [] && ! $request->user()->canAuthorizeOverrides(),
            ]);
        }

        $return = $this->returns->create($request->user(), $sale, $request->returnData());
        $sale->refresh()->load(['customer', 'cashier', 'store', 'lines.product', 'returns' => fn ($query) => $query->with(['user', 'lines.product', 'authorizations.authorizer'])->latest('id')])->loadCount('returns');

        return (new SaleReturnResource($return->load(['user', 'lines.product', 'authorizations.authorizer'])))
            ->additional(['number' => $return->number, 'sale' => new SaleResource($sale)])
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }
}
