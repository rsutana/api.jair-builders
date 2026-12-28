<?php

namespace App\Models;

use App\Models\Concerns\BelongsToStore;
use Carbon\CarbonImmutable;
use Database\Factories\TimeShiftFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One time in to time out. `work_date` is the day it started, also when it ends after midnight.
 *
 * @property int $user_id
 * @property CarbonImmutable $work_date
 * @property CarbonImmutable $started_at
 * @property CarbonImmutable|null $ended_at
 */
class TimeShift extends Model
{
    /** @use HasFactory<TimeShiftFactory> */
    use BelongsToStore, HasFactory;

    /**
     * An open shift older than this was forgotten: nobody timed out.
     */
    public const MAX_HOURS = 16;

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
            'work_date' => 'date',
            'started_at' => 'datetime',
            'ended_at' => 'datetime',
        ];
    }

    public static function forgottenBefore(): CarbonImmutable
    {
        return CarbonImmutable::now()->subHours(self::MAX_HOURS);
    }

    public function isMissingTimeOut(): bool
    {
        return $this->ended_at === null && $this->started_at->lessThanOrEqualTo(self::forgottenBefore());
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<TimeEntry, $this>
     */
    public function entries(): HasMany
    {
        return $this->hasMany(TimeEntry::class);
    }
}
