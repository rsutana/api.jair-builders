<?php

namespace App\Models\Concerns;

use App\Models\Store;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A record that happened in one store. Queries choose their stores with `inStores()`: there is no global
 * scope, because the queue, customer balances and the company's cost need every store. A record in the URL
 * is checked by the EnsureStoreAccess middleware.
 *
 * @property int $store_id
 */
trait BelongsToStore
{
    /**
     * @return BelongsTo<Store, $this>
     */
    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    /**
     * @param  Builder<static>  $query
     * @param  list<int>  $storeIds
     */
    public function scopeInStores(Builder $query, array $storeIds): void
    {
        $query->whereIn($this->qualifyColumn('store_id'), $storeIds);
    }
}
