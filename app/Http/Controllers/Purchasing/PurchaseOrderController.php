<?php

namespace App\Http\Controllers\Purchasing;

use App\Http\Controllers\Controller;
use App\Http\Requests\Purchasing\StorePurchaseOrderRequest;
use App\Http\Requests\Purchasing\UpdatePurchaseOrderRequest;
use App\Http\Resources\ProductResource;
use App\Http\Resources\PurchaseOrderResource;
use App\Models\Lookups\PurchaseOrderStatus;
use App\Models\PurchaseOrder;
use App\Services\PurchaseOrderService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class PurchaseOrderController extends Controller
{
    public function __construct(private PurchaseOrderService $orders) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        abort_unless($request->user()->can('manage-purchasing'), 403);
        $status = $request->query('status');

        $orders = PurchaseOrder::query()
            ->with(['supplier', 'lines.product'])
            ->when($status === 'open', fn (Builder $query) => $query->whereIn('status', [PurchaseOrderStatus::DRAFT, PurchaseOrderStatus::ORDERED, PurchaseOrderStatus::PARTIALLY_RECEIVED]))
            ->when(is_string($status) && PurchaseOrderStatus::cached()->has($status), fn (Builder $query) => $query->where('status', $status))
            ->orderByRaw("CASE status WHEN 'ordered' THEN 0 WHEN 'partially_received' THEN 1 WHEN 'draft' THEN 2 ELSE 3 END")
            ->latest('id')
            ->paginate(50);

        return PurchaseOrderResource::collection($orders);
    }

    public function show(Request $request, PurchaseOrder $purchaseOrder): PurchaseOrderResource
    {
        abort_unless($request->user()->can('manage-purchasing'), 403);

        return new PurchaseOrderResource($purchaseOrder->load(['supplier', 'creator', 'lines.product', 'receipts.receiver', 'receipts.lines.product']));
    }

    public function store(StorePurchaseOrderRequest $request): JsonResponse
    {
        $order = $this->orders->create($request->user(), $request->orderData());

        return (new PurchaseOrderResource($order->load(['supplier', 'creator', 'lines.product'])))->response()->setStatusCode(201);
    }

    public function update(UpdatePurchaseOrderRequest $request, PurchaseOrder $purchaseOrder): PurchaseOrderResource
    {
        $order = $this->orders->update($purchaseOrder, $request->orderData());

        return new PurchaseOrderResource($order->refresh()->load(['supplier', 'creator', 'lines.product']));
    }

    /**
     * Products below their reorder level, for building a new purchase order.
     */
    public function suggestions(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('manage-purchasing'), 403);
        $supplierId = $request->integer('supplier_id') ?: null;

        return response()->json(['data' => array_map(fn (array $row): array => [
            'product' => new ProductResource($row['product']),
            'available' => $row['available'],
            'on_order' => $row['on_order'],
            'suggested' => $row['suggested'],
        ], $this->orders->reorderSuggestions($supplierId))]);
    }
}
