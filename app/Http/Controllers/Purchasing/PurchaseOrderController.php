<?php

namespace App\Http\Controllers\Purchasing;

use App\Http\Controllers\Controller;
use App\Http\Requests\Purchasing\StorePurchaseOrderRequest;
use App\Http\Requests\Purchasing\UpdatePurchaseOrderRequest;
use App\Http\Resources\ProductOptionResource;
use App\Http\Resources\PurchaseOrderListResource;
use App\Http\Resources\PurchaseOrderResource;
use App\Models\Lookups\PurchaseOrderStatus;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Services\CurrentStore;
use App\Services\PurchaseOrderService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class PurchaseOrderController extends Controller
{
    public function __construct(private PurchaseOrderService $orders, private CurrentStore $store) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        abort_unless($request->user()->can('manage-purchasing'), 403);
        $status = $request->query('status');

        $orders = PurchaseOrder::query()
            ->with(['supplier:id,name', 'store:id,name'])
            ->withCount('lines')
            ->withSum('lines', 'qty_ordered')
            ->withSum('lines', 'qty_received')
            ->withSum('lines', 'qty_damaged')
            ->inStores($this->store->ids())
            ->when($status === 'open', fn (Builder $query) => $query->whereIn('status', [PurchaseOrderStatus::DRAFT, PurchaseOrderStatus::ORDERED, PurchaseOrderStatus::PARTIALLY_RECEIVED]))
            ->when(is_string($status) && PurchaseOrderStatus::cached()->has($status), fn (Builder $query) => $query->where('status', $status))
            ->orderByRaw("CASE status WHEN 'ordered' THEN 0 WHEN 'partially_received' THEN 1 WHEN 'draft' THEN 2 ELSE 3 END")
            ->latest('id')
            ->paginate(50);

        return PurchaseOrderListResource::collection($orders);
    }

    public function show(Request $request, PurchaseOrder $purchaseOrder): PurchaseOrderResource
    {
        abort_unless($request->user()->can('manage-purchasing'), 403);

        return new PurchaseOrderResource($this->withStock($purchaseOrder)->load(['receipts.receiver', 'receipts.lines.product']));
    }

    public function store(StorePurchaseOrderRequest $request): JsonResponse
    {
        $order = $this->orders->create($request->user(), $this->store->require(), $request->orderData());

        return (new PurchaseOrderResource($this->withStock($order)))->response()->setStatusCode(201);
    }

    public function update(UpdatePurchaseOrderRequest $request, PurchaseOrder $purchaseOrder): PurchaseOrderResource
    {
        $order = $this->orders->update($purchaseOrder, $request->orderData());

        return new PurchaseOrderResource($this->withStock($order->refresh()));
    }

    /**
     * Products below their reorder level in a store, for building a new purchase order.
     */
    public function suggestions(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('manage-purchasing'), 403);
        $supplierId = $request->integer('supplier_id') ?: null;

        return response()->json(['data' => array_map(fn (array $row): array => [
            'store_id' => $row['store']->id,
            'product' => new ProductOptionResource($row['product']),
            'available' => $row['available'],
            'on_order' => $row['on_order'],
            'suggested' => $row['suggested'],
        ], $this->orders->reorderSuggestions($this->store->ids(), $supplierId))]);
    }

    /**
     * With what the store that ordered has now.
     */
    private function withStock(PurchaseOrder $order): PurchaseOrder
    {
        $order->load(['supplier', 'store', 'creator', 'lines.product']);
        Product::loadStock($order->lines->pluck('product'), [$order->store_id]);

        return $order;
    }
}
