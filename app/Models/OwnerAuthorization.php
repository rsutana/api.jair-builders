<?php

namespace App\Models;

use App\Enums\AuthorizationAction;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * @property AuthorizationAction $action
 * @property array<string, mixed>|null $context
 * @property CarbonImmutable $expires_at
 * @property CarbonImmutable|null $used_at
 */
class OwnerAuthorization extends Model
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
        return [
            'action' => AuthorizationAction::class,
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
