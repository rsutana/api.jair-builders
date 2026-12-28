<?php

namespace App\Http\Controllers\Sales;

use App\Http\Controllers\Controller;
use App\Http\Requests\HeldSale\StoreHeldSaleRequest;
use App\Http\Resources\HeldSaleResource;
use App\Models\Customer;
use App\Models\HeldSale;
use App\Models\HeldSaleLine;
use App\Models\Product;
use App\Services\CurrentStore;
use App\Services\HeldSaleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class HeldSaleController extends Controller
{
    public function __construct(private HeldSaleService $held, private CurrentStore $store) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        abort_unless($request->user()->can('use-pos'), 403);

        return HeldSaleResource::collection($this->withStock(
            ...HeldSale::query()->inStores($this->store->ids())->whereNull('released_at')->latest('id')->get()->all()
        ));
    }

    public function store(StoreHeldSaleRequest $request): JsonResponse
    {
        $held = $this->held->hold($request->user(), $this->store->require(), Customer::query()->findOrFail((int) $request->validated('customer_id')), $request->cartLines());

        return (new HeldSaleResource($this->withStock($held)[0]))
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

        return new HeldSaleResource($this->withStock($held)[0]);
    }

    public function destroy(Request $request, HeldSale $heldSale): Response
    {
        abort_unless($request->user()->can('use-pos'), 403);

        $this->held->release($heldSale);

        return response()->noContent();
    }

    /**
     * With prices and stock of the store that holds the cart, so the POS can go on with it.
     *
     * @return list<HeldSale>
     */
    private function withStock(HeldSale ...$held): array
    {
        $held = array_values($held);

        foreach ($held as $sale) {
            $sale->load(['customer', 'user', 'lines.product.stocks.store']);
            Product::loadStock($sale->lines->map(fn (HeldSaleLine $line): Product => $line->product), [$sale->store_id]);
        }

        return $held;
    }
}
