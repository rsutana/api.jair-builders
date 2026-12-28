<?php

namespace App\Models;

use App\Models\Concerns\BelongsToStore;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property CarbonImmutable|null $released_at
 */
class HeldSale extends Model
{
    use BelongsToStore;

    /**
     * @var list<string>
     */
    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'released_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * At today's prices; the counter quotes it again when it is resumed. Needs the products with the stock of its store.
     */
    public function estimatedTotal(): float
    {
        return round($this->lines->sum(fn (HeldSaleLine $line): float => (float) $line->qty * $line->product->prices()->forQty((float) $line->qty) * (1 - (float) $line->discount_pct / 100)), 2);
    }

    /**
     * @return HasMany<HeldSaleLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(HeldSaleLine::class);
    }
}
