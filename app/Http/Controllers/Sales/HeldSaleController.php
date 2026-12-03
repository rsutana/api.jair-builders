<?php

namespace App\Http\Controllers\Sales;

use App\Http\Controllers\Controller;
use App\Http\Requests\HeldSale\StoreHeldSaleRequest;
use App\Http\Resources\HeldSaleResource;
use App\Models\Customer;
use App\Models\HeldSale;
use App\Services\HeldSaleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class HeldSaleController extends Controller
{
    public function __construct(private HeldSaleService $held) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        abort_unless($request->user()->can('use-pos'), 403);

        return HeldSaleResource::collection(
            HeldSale::query()->whereNull('released_at')->with(['customer', 'user', 'lines.product'])->latest('id')->get()
        );
    }

    public function store(StoreHeldSaleRequest $request): JsonResponse
    {
        $held = $this->held->hold($request->user(), Customer::query()->findOrFail((int) $request->validated('customer_id')), $request->cartLines());

        return (new HeldSaleResource($held->load(['customer', 'user', 'lines.product'])))
            ->response()
            ->setStatusCode(201);
    }

    /**
     * Release the reservation and hand the cart back to the POS.
     */
    public function resume(Request $request, HeldSale $heldSale): HeldSaleResource
    {
        abort_unless($request->user()->can('use-pos'), 403);
        abort_if($heldSale->released_at !== null, 410, 'This sale was already resumed or released.');

        $held = $this->held->release($heldSale);

        return new HeldSaleResource($held->load(['customer', 'user', 'lines.product']));
    }

    public function destroy(Request $request, HeldSale $heldSale): Response
    {
        abort_unless($request->user()->can('use-pos'), 403);

        $this->held->release($heldSale);

        return response()->noContent();
    }
}
