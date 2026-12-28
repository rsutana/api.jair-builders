<?php

namespace Database\Factories;

use App\Models\Store;
use App\Models\TimeShift;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TimeShift>
 */
class TimeShiftFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $start = CarbonImmutable::yesterday()->setTime(8, 0);

        return [
            'store_id' => fn (): int => (int) Store::query()->min('id'),
            'user_id' => User::factory()->employee(),
            'work_date' => $start->toDateString(),
            'started_at' => $start,
            'ended_at' => $start->addHours(9),
        ];
    }

    /**
     * A closed shift from `start` to `end` with one work entry.
     */
    public function worked(string $start, string $end): static
    {
        $from = CarbonImmutable::parse($start);
        $to = CarbonImmutable::parse($end);

        return $this->state(['work_date' => $from->toDateString(), 'started_at' => $from, 'ended_at' => $to])
            ->afterCreating(function (TimeShift $shift): void {
                TimeEntryFactory::new()->create([
                    'time_shift_id' => $shift->id, 'user_id' => $shift->user_id, 'started_at' => $shift->started_at, 'ended_at' => $shift->ended_at,
                ]);
            });
    }
}
