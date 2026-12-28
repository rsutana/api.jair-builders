<?php

namespace App\Http\Controllers\Sales;

use App\Http\Controllers\Controller;
use App\Http\Requests\HeldSale\StoreHeldSaleRequest;
use App\Http\Resources\HeldSaleListResource;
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

        $held = HeldSale::query()->inStores($this->store->ids())->whereNull('released_at')->latest('id')->get();

        // Store by store: a product is one shared object, with the prices of one store.
        foreach ($held->groupBy('store_id') as $storeId => $sales) {
            $sales->load(['customer:id,name', 'user:id,name', 'lines.product']);
            Product::loadStock($sales->flatMap(fn (HeldSale $sale) => $sale->lines->pluck('product')), [(int) $storeId]);
        }

        return HeldSaleListResource::collection($held);
    }

    public function store(StoreHeldSaleRequest $request): JsonResponse
    {
        $held = $this->held->hold($request->user(), $this->store->require(), Customer::query()->findOrFail((int) $request->validated('customer_id')), $request->cartLines());

        return (new HeldSaleResource($this->withStock($held)))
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

        return new HeldSaleResource($this->withStock($held));
    }

    public function destroy(Request $request, HeldSale $heldSale): Response
    {
        abort_unless($request->user()->can('use-pos'), 403);

        $this->held->release($heldSale);

        return response()->noContent();
    }

    /**
     * With prices and stock of the store that holds the cart, so the POS can go on with it.
     */
    private function withStock(HeldSale $held): HeldSale
    {
        $held->load(['customer', 'user', 'lines.product' => ['category:id,name,icon', 'brand:id,name', 'stocks.store']]);
        Product::loadStock($held->lines->map(fn (HeldSaleLine $line): Product => $line->product), [$held->store_id]);

        return $held;
    }
}
