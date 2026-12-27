<?php

namespace Database\Factories;

use App\Models\Lookups\TimeEntryType;
use App\Models\TimeEntry;
use App\Models\TimeShift;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TimeEntry>
 */
class TimeEntryFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'time_shift_id' => TimeShift::factory(),
            'user_id' => fn (array $attributes): int => TimeShift::query()->whereKey($attributes['time_shift_id'])->sole()->user_id,
            'type' => TimeEntryType::WORK,
            'started_at' => fn (array $attributes) => TimeShift::query()->whereKey($attributes['time_shift_id'])->sole()->started_at,
            'ended_at' => fn (array $attributes) => TimeShift::query()->whereKey($attributes['time_shift_id'])->sole()->ended_at,
        ];
    }
}
