<?php

namespace App\Models;

use App\Models\Lookups\TransferStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Stock on its way from one store to another (TRF-…, numbered by the store that sends).
 *
 * @property int $from_store_id
 * @property int $to_store_id
 * @property string $status
 * @property CarbonImmutable|null $closed_at Received or cancelled
 */
class StockTransfer extends Model
{
    /**
     * @var list<string>
     */
    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['closed_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<Store, $this>
     */
    public function fromStore(): BelongsTo
    {
        return $this->belongsTo(Store::class, 'from_store_id');
    }

    /**
     * @return BelongsTo<Store, $this>
     */
    public function toStore(): BelongsTo
    {
        return $this->belongsTo(Store::class, 'to_store_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    /**
     * @return HasMany<StockTransferLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(StockTransferLine::class);
    }

    /**
     * Only means something once received.
     *
     * @return HasMany<StockTransferLine, $this>
     */
    public function missingLines(): HasMany
    {
        return $this->lines()->missing();
    }

    public function isInTransit(): bool
    {
        return $this->status === TransferStatus::IN_TRANSIT;
    }

    /**
     * Sent from or to one of these stores.
     *
     * @param  Builder<StockTransfer>  $query
     * @param  list<int>  $storeIds
     */
    public function scopeBetweenStores(Builder $query, array $storeIds): void
    {
        $query->where(fn (Builder $either) => $either->whereIn('from_store_id', $storeIds)->orWhereIn('to_store_id', $storeIds));
    }
}
