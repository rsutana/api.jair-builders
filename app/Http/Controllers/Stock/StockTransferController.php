<?php

namespace App\Http\Controllers\Stock;

use App\Http\Controllers\Controller;
use App\Http\Requests\Transfer\CancelTransferRequest;
use App\Http\Requests\Transfer\IndexTransferRequest;
use App\Http\Requests\Transfer\ReceiveTransferRequest;
use App\Http\Requests\Transfer\SendTransferRequest;
use App\Http\Resources\StockTransferListResource;
use App\Http\Resources\StockTransferResource;
use App\Models\Lookups\TransferStatus;
use App\Models\StockTransfer;
use App\Models\Store;
use App\Services\CurrentStore;
use App\Services\StockTransferService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class StockTransferController extends Controller
{
    /**
     * @var list<string>
     */
    private const DETAILS = ['fromStore', 'toStore', 'sender', 'closer', 'lines.product'];

    public function __construct(private StockTransferService $transfers, private CurrentStore $store) {}

    public function index(IndexTransferRequest $request): AnonymousResourceCollection
    {
        $search = trim((string) $request->validated('search'));
        $transfers = $this->filtered($request->validated('filter') ?? 'incoming')
            ->with(['fromStore:id,name', 'toStore:id,name', 'sender:id,name'])
            ->withCount('lines')
            ->withExists('missingLines as has_missing_lines')
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $either) => $either
                ->where('number', 'like', "%{$search}%")
                ->orWhereHas('lines.product', fn (Builder $product) => $product->search($search))))
            ->latest('id')
            ->paginate((int) ($request->validated('per_page') ?? 50))
            ->withQueryString();

        return StockTransferListResource::collection($transfers)->additional(['meta' => ['counts' => [
            'incoming' => $this->filtered('incoming')->count(),
            'sent' => $this->filtered('sent')->count(),
        ]]]);
    }

    public function show(StockTransfer $transfer): StockTransferResource
    {
        Gate::authorize('view', $transfer);

        return new StockTransferResource($transfer->load(self::DETAILS));
    }

    public function store(SendTransferRequest $request): JsonResponse
    {
        $transfer = $this->transfers->send(
            $request->user(),
            $this->store->require(),
            Store::query()->findOrFail((int) $request->validated('to_store_id')),
            $request->transferLines(),
            $request->validated('note'),
        );

        return $this->answer($transfer)->response()->setStatusCode(201);
    }

    public function receive(ReceiveTransferRequest $request, StockTransfer $transfer): StockTransferResource
    {
        return $this->answer($this->transfers->receive($request->user(), $transfer, $request->counts(), $request->validated('note')));
    }

    public function cancel(CancelTransferRequest $request, StockTransfer $transfer): StockTransferResource
    {
        return $this->answer($this->transfers->cancel($request->user(), $transfer, $request->validated('note')));
    }

    private function answer(StockTransfer $transfer): StockTransferResource
    {
        return (new StockTransferResource($transfer->load(self::DETAILS)))->additional(['number' => $transfer->number]);
    }

    /**
     * @return Builder<StockTransfer>
     */
    private function filtered(string $filter): Builder
    {
        $storeIds = $this->store->ids();

        return match ($filter) {
            'sent' => StockTransfer::query()->where('status', TransferStatus::IN_TRANSIT)->whereIn('from_store_id', $storeIds),
            'done' => StockTransfer::query()->where('status', '!=', TransferStatus::IN_TRANSIT)->betweenStores($storeIds),
            default => StockTransfer::query()->where('status', TransferStatus::IN_TRANSIT)->whereIn('to_store_id', $storeIds),
        };
    }
}
