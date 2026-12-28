<?php

namespace App\Http\Controllers\Stock;

use App\Http\Controllers\Controller;
use App\Http\Requests\Stock\IndexMovementRequest;
use App\Http\Resources\StockMovementResource;
use App\Models\StockMovement;
use App\Services\CurrentStore;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class StockMovementController extends Controller
{
    public function index(IndexMovementRequest $request, CurrentStore $store): AnonymousResourceCollection
    {
        $search = trim((string) $request->validated('search'));

        $movements = StockMovement::query()
            ->with(['product:id,name,unit', 'store:id,name', 'user:id,name'])
            ->inStores($store->ids())
            ->when($request->validated('product_id'), fn (Builder $query, int|string $id) => $query->where('product_id', $id))
            ->when($request->validated('type'), fn (Builder $query, string $type) => $query->where('type', $type))
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $inner) => $inner
                ->where('reference_number', 'like', "%{$search}%")
                ->orWhereHas('product', fn (Builder $product) => $product->search($search))))
            ->latest('id')
            ->paginate((int) ($request->validated('per_page') ?? 50))
            ->withQueryString();

        return StockMovementResource::collection($movements);
    }
}
