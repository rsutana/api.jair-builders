<?php

namespace App\Models;

use App\Models\Concerns\BelongsToStore;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * @property string $action
 * @property array<string, mixed>|null $context
 * @property CarbonImmutable $expires_at
 * @property CarbonImmutable|null $used_at
 */
class OwnerAuthorization extends Model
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
            'context' => 'array',
            'amount' => 'decimal:2',
            'expires_at' => 'datetime',
            'used_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function authorizer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'authorized_by');
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function usedFor(): MorphTo
    {
        return $this->morphTo(__FUNCTION__, 'used_for_type', 'used_for_id');
    }
}
