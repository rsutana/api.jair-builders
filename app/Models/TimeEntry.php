<?php

namespace App\Models;

use App\Models\Lookups\TimeEntryType;
use Carbon\CarbonImmutable;
use Database\Factories\TimeEntryFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One stretch of work or break inside a shift; a row in the time reports.
 *
 * @property int $user_id
 * @property int $time_shift_id
 * @property string $type
 * @property CarbonImmutable $started_at
 * @property CarbonImmutable|null $ended_at
 * @property CarbonImmutable|null $corrected_at
 * @property string|null $correction_reason
 */
class TimeEntry extends Model
{
    /** @use HasFactory<TimeEntryFactory> */
    use HasFactory;

    public const CLOSED = 'closed';

    public const RUNNING = 'running';

    public const MISSING_TIME_OUT = 'missing_time_out';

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
            'started_at' => 'datetime',
            'ended_at' => 'datetime',
            'corrected_at' => 'datetime',
        ];
    }

    /**
     * Length in hours, rounded so the rows of a report add up to its total. Unfinished: null.
     */
    public function hours(): ?float
    {
        return $this->ended_at === null ? null : round($this->started_at->diffInSeconds($this->ended_at) / 3600, 2);
    }

    /**
     * Hours that count as worked: none for a break or an unfinished entry.
     */
    public function countedHours(): float
    {
        return TimeEntryType::isCounted($this->type) ? (float) $this->hours() : 0.0;
    }

    public function state(): string
    {
        return match (true) {
            $this->ended_at !== null => self::CLOSED,
            $this->shift?->isMissingTimeOut() ?? false => self::MISSING_TIME_OUT,
            default => self::RUNNING,
        };
    }

    /**
     * @return BelongsTo<TimeShift, $this>
     */
    public function shift(): BelongsTo
    {
        return $this->belongsTo(TimeShift::class, 'time_shift_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function corrector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'corrected_by');
    }

    /**
     * @return BelongsTo<TimePunch, $this>
     */
    public function startPunch(): BelongsTo
    {
        return $this->belongsTo(TimePunch::class, 'start_punch_id');
    }

    /**
     * @return BelongsTo<TimePunch, $this>
     */
    public function endPunch(): BelongsTo
    {
        return $this->belongsTo(TimePunch::class, 'end_punch_id');
    }
}
