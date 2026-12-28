<?php

namespace App\Models;

use Database\Factories\StoreFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/**
 * A branch. Empty address, TIN or receipt footer: the company's from the store settings.
 *
 * @property int $id
 * @property string $code Part of its document numbers, fixed once a document has one
 * @property string $name
 * @property bool $is_active
 */
class Store extends Model
{
    /** @use HasFactory<StoreFactory> */
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    protected static function booted(): void
    {
        // Every product has a stock row in every store.
        static::created(function (Store $store): void {
            DB::table('product_stocks')->insertUsing(
                ['product_id', 'store_id', 'created_at', 'updated_at'],
                DB::table('products')->selectRaw('id, ?, ?, ?', [$store->id, now(), now()]),
            );
        });
    }

    /**
     * @return BelongsToMany<User, $this>
     */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class);
    }

    /**
     * @return HasMany<ProductStock, $this>
     */
    public function stocks(): HasMany
    {
        return $this->hasMany(ProductStock::class);
    }
}
