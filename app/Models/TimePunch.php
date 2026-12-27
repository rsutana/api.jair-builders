<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One tap on the time clock with where, when and on what phone it happened. Never edited:
 * corrections change the entries, not the punches.
 *
 * @property string $type
 * @property CarbonImmutable $punched_at
 * @property CarbonImmutable|null $device_time
 */
class TimePunch extends Model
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
            'punched_at' => 'datetime',
            'device_time' => 'datetime',
            'latitude' => 'float',
            'longitude' => 'float',
            'location_accuracy_m' => 'integer',
        ];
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
}
