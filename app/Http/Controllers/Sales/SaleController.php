<?php

namespace App\Http\Controllers\Sales;

use App\Http\Controllers\Controller;
use App\Http\Requests\Sale\IndexSaleRequest;
use App\Http\Requests\Sale\StoreSaleRequest;
use App\Http\Resources\SaleListResource;
use App\Http\Resources\SaleResource;
use App\Models\Product;
use App\Models\Sale;
use App\Services\CurrentStore;
use App\Services\SaleService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

class SaleController extends Controller
{
    public function __construct(private SaleService $sales, private CurrentStore $store) {}

    public function index(IndexSaleRequest $request): AnonymousResourceCollection
    {
        $search = trim((string) $request->validated('search'));
        $period = $request->validated('period') ?? 'today';

        $sales = Sale::query()
            ->with(['customer:id,name', 'cashier:id,name', 'store:id,name'])
            ->inStores($this->store->ids())
            ->unless($request->user()->can('view-all-sales'), fn (Builder $query) => $query->where('cashier_id', $request->user()->id))
            ->when($search !== '', fn (Builder $query) => $query->where('number', 'like', "%{$search}%"))
            ->when($search === '', fn (Builder $query) => match ($period) {
                'today' => $query->whereDate('created_at', today()),
                'yesterday' => $query->whereDate('created_at', today()->subDay()),
                'week' => $query->where('created_at', '>=', today()->subDays(6)),
                'month' => $query->where('created_at', '>=', today()->startOfMonth()),
                'custom' => $query->whereBetween('created_at', [
                    CarbonImmutable::parse($request->validated('from'))->startOfDay(),
                    CarbonImmutable::parse($request->validated('to'))->endOfDay(),
                ]),
                default => $query,
            })
            ->when($request->validated('customer_id'), fn (Builder $query, int|string $id) => $query->where('customer_id', $id))
            ->when($request->validated('status'), fn (Builder $query, string $status) => $query->where('status', $status))
            ->latest('id')
            ->paginate((int) ($request->validated('per_page') ?? 50))
            ->withQueryString();

        return SaleListResource::collection($sales);
    }

    public function show(Request $request, Sale $sale): SaleResource
    {
        Gate::authorize('view', $sale);

        return new SaleResource($this->loadDetail($sale));
    }

    public function store(StoreSaleRequest $request): JsonResponse
    {
        $sale = $this->sales->complete($request->user(), $this->store->require(), $request->saleData(), $request->idempotencyKey());

        return (new SaleResource($this->loadDetail($sale)))
            ->response()
            ->setStatusCode($sale->wasRecentlyCreated ? Response::HTTP_CREATED : Response::HTTP_OK);
    }

    private function loadDetail(Sale $sale): Sale
    {
        $sale->load([
            'customer', 'cashier', 'store', 'voider', 'lines.product',
            'returns' => fn ($query) => $query->with(['user', 'lines.product', 'authorizations.authorizer'])->latest('id'),
        ])->loadCount('returns');
        Product::loadStock($sale->lines->pluck('product'), [$sale->store_id]);

        return $sale;
    }
}
