<?php

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use App\Models\DocumentSequence;
use App\Models\Lookups\PurchaseOrderStatus;
use App\Models\Lookups\TransferStatus;
use App\Models\ProductStock;
use App\Models\PurchaseOrder;
use App\Models\StockTransfer;
use App\Models\Store;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Branches. A store is closed, never deleted: its documents stay.
 */
class StoreService
{
    public function __construct(private AuditService $audit) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(User $actor, array $data): Store
    {
        return DB::transaction(function () use ($actor, $data): Store {
            $store = Store::query()->create([...$data, 'is_active' => true]);
            $this->audit->record($actor, 'store.created', $store, [], $store->only(['code', 'name']));

            return $store;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(User $actor, Store $store, array $data): Store
    {
        return DB::transaction(function () use ($actor, $store, $data): Store {
            $store = Store::query()->lockForUpdate()->findOrFail($store->id);
            $store->fill($data);

            if ($store->isDirty('code') && $this->isCodeLocked($store->getOriginal('code'))) {
                throw new BusinessRuleException('Documents already have this code in their number, so it can’t change.', ['code' => ['Already used in document numbers.']]);
            }

            if ($store->isDirty('is_active') && ! $store->is_active) {
                $this->ensureCanClose($store);
            }

            if ($store->isDirty()) {
                $old = array_intersect_key($store->getOriginal(), $store->getDirty());
                $new = $store->getDirty();
                $store->save();
                $this->audit->record($actor, 'store.updated', $store, $old, $new);
            }

            return $store;
        });
    }

    /**
     * A number of the store was given out, so the code is on paper.
     */
    public function isCodeLocked(string $code): bool
    {
        return DocumentSequence::query()->where('series', $code)->exists();
    }

    private function ensureCanClose(Store $store): void
    {
        $hasStock = ProductStock::query()->inStores([$store->id])
            ->where(fn (Builder $query) => $query->where('qty_on_hand', '!=', 0)->orWhere('qty_reserved', '!=', 0)->orWhere('qty_damaged', '!=', 0))
            ->exists();
        $hasOrders = PurchaseOrder::query()->inStores([$store->id])
            ->whereIn('status', [PurchaseOrderStatus::DRAFT, PurchaseOrderStatus::ORDERED, PurchaseOrderStatus::PARTIALLY_RECEIVED])
            ->exists();
        $hasTransfers = StockTransfer::query()->betweenStores([$store->id])->where('status', TransferStatus::IN_TRANSIT)->exists();

        $reason = match (true) {
            Store::query()->where('is_active', true)->whereKeyNot($store->id)->doesntExist() => 'At least one store must stay open.',
            $hasStock => "{$store->name} still has stock. Transfer or adjust it to 0 first.",
            $hasOrders => "{$store->name} has open purchase orders. Receive or cancel them first.",
            $hasTransfers => "{$store->name} has transfers on their way. Receive or cancel them first.",
            default => null,
        };

        if ($reason !== null) {
            throw new BusinessRuleException($reason, ['is_active' => [$reason]]);
        }
    }
}
