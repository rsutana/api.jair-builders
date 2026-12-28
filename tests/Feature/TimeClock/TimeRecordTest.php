<?php

use App\Models\AuditLog;
use App\Models\Lookups\TimePunchType;
use App\Models\TimeEntry;
use App\Models\TimeShift;
use App\Models\User;
use App\Services\TimeClockService;

/**
 * @param  list<array{0: string, 1: string}>  $taps
 */
function clockDay(User $employee, array $taps): void
{
    foreach ($taps as [$time, $type]) {
        test()->travelTo($time);
        app(TimeClockService::class)->punch($employee, mainStore(...), $type, [
            'ip_address' => '203.0.113.9', 'latitude' => 14.5995, 'longitude' => 120.9842, 'location_accuracy_m' => 18,
            'device_id' => 'abc', 'device_model' => 'SM-A546E', 'platform' => 'Android', 'user_agent' => null, 'device_time' => null,
        ]);
    }
}

beforeEach(function () {
    seedStore();
    $this->owner = actingAsOwner(['name' => 'Ana Reyes']);
    $this->rey = makeEmployee(['name' => 'Rey Mendoza']);
    clockDay($this->rey, [
        ['2026-12-21 08:00:00', TimePunchType::TIME_IN], ['2026-12-21 12:00:00', TimePunchType::BREAK_START],
        ['2026-12-21 12:30:00', TimePunchType::BREAK_END], ['2026-12-21 17:00:00', TimePunchType::TIME_OUT],
    ]);
    [$this->morning, $this->break, $this->afternoon] = TimeEntry::query()->orderBy('id')->get()->all();
    $this->travelTo('2026-12-22 18:00:00');
});

it('lists everyone, and shows where and how was tapped only for the entry that is opened', function () {
    TimeShift::factory()->for(makeEmployee(['name' => 'Ben Aquino']))->worked('2026-12-21 08:00:00', '2026-12-21 10:00:00')->create();

    $this->getJson('/api/v1/time-records')
        ->assertOk()
        ->assertJsonPath('data.*.employee.name', ['Ben Aquino', 'Rey Mendoza', 'Rey Mendoza', 'Rey Mendoza'])
        ->assertJsonMissingPath('data.1.start_punch')
        ->assertJsonMissingPath('data.1.end_punch')
        ->assertDontSee('203.0.113.9')
        ->assertJsonPath('meta.total_hours', 10.5)
        ->assertJsonPath('meta.employees.*.name', ['Ben Aquino', 'Rey Mendoza']);

    $this->getJson("/api/v1/time-records/{$this->morning->id}")
        ->assertOk()
        ->assertJsonPath('employee.name', 'Rey Mendoza')
        ->assertJsonPath('end_punch.ip_address', '203.0.113.9')
        ->assertJsonPath('end_punch.device_model', 'SM-A546E')
        ->assertJsonPath('end_punch.latitude', 14.5995);
});

it('filters by employee and by missing time out', function () {
    $ben = makeEmployee(['name' => 'Ben Aquino']);
    clockDay($ben, [['2026-12-21 08:00:00', TimePunchType::TIME_IN]]);
    $this->travelTo('2026-12-22 18:00:00');

    $this->getJson("/api/v1/time-records?user_id={$ben->id}")->assertJsonCount(1, 'data')->assertJsonPath('meta.total_hours', 0);
    $this->getJson('/api/v1/time-records?is_missing=1')->assertJsonPath('data.*.employee.name', ['Ben Aquino'])->assertJsonPath('meta.missing_count', 1);
});

it('shows where everyone is today', function () {
    $people = collect(['Ben Working', 'Cara Break', 'Dan Done', 'Eve Night', 'Fay Forgot'])->mapWithKeys(fn (string $name) => [strtok($name, ' ') => makeEmployee(['name' => $name])]);
    makeEmployee(['name' => 'Gus Left', 'is_active' => false]);
    makeEmployee(['name' => 'Hal No Login', 'login_pin' => null]);
    clockDay($people['Fay'], [['2026-12-22 00:30:00', TimePunchType::TIME_IN]]);
    clockDay($people['Eve'], [['2026-12-21 22:00:00', TimePunchType::TIME_IN]]);
    clockDay($people['Ben'], [['2026-12-22 08:00:00', TimePunchType::TIME_IN], ['2026-12-22 10:00:00', TimePunchType::TIME_OUT], ['2026-12-22 11:00:00', TimePunchType::TIME_IN]]);
    clockDay($people['Cara'], [['2026-12-22 08:00:00', TimePunchType::TIME_IN], ['2026-12-22 12:00:00', TimePunchType::BREAK_START]]);
    clockDay($people['Dan'], [['2026-12-22 08:00:00', TimePunchType::TIME_IN], ['2026-12-22 12:30:00', TimePunchType::TIME_OUT]]);

    $board = function (string $now): array {
        $this->travelTo($now);

        return $this->getJson('/api/v1/time-records/today')->assertOk()->json('people');
    };

    expect(array_column($board('2026-12-22 13:00:00'), 'state', 'name'))->toBe([
        'Ben Working' => 'working', 'Cara Break' => 'on_break', 'Dan Done' => 'done', 'Eve Night' => 'working', 'Fay Forgot' => 'working', 'Rey Mendoza' => 'not_in',
    ]);

    // Over 16 hours after the time in: Eve's shift was yesterday's, Fay's today's.
    $later = collect($board('2026-12-22 17:00:00'))->keyBy('name');
    expect($later['Eve Night']['state'])->toBe('not_in')
        ->and($later['Fay Forgot'])->toMatchArray(['state' => 'done', 'last_out' => null, 'hours' => 0])
        ->and($later['Dan Done'])->toMatchArray(['last_out' => '2026-12-22T12:30:00+08:00', 'hours' => 4.5, 'mobile' => $people['Dan']->mobile])
        ->and($later['Ben Working'])->toMatchArray(['first_in' => '2026-12-22T08:00:00+08:00', 'since' => '2026-12-22T11:00:00+08:00', 'last_out' => null, 'hours' => 2]);
});

it('closes a forgotten shift and logs who changed what', function () {
    clockDay($this->rey, [['2026-12-22 08:00:00', TimePunchType::TIME_IN]]);
    $this->travelTo('2026-12-23 09:00:00');
    $entry = TimeEntry::query()->latest('id')->first();

    $this->patchJson("/api/v1/time-records/{$entry->id}", ['ended_at' => '2026-12-22T17:00', 'reason' => 'Forgot, confirmed by Liza'])
        ->assertOk()
        ->assertJsonPath('hours', 9)
        ->assertJsonPath('state', 'closed')
        ->assertJsonPath('correction.by', 'Ana Reyes')
        ->assertJsonPath('correction.reason', 'Forgot, confirmed by Liza')
        ->assertJsonPath('end_punch', null);

    expect($entry->shift()->sole()->ended_at->format('Y-m-d H:i'))->toBe('2026-12-22 17:00');
    $log = AuditLog::query()->where('action', 'time_entry.corrected')->sole();
    expect($log->old_values)->toBe(['started_at' => '2026-12-22 08:00:00', 'ended_at' => null])
        ->and($log->new_values)->toBe(['started_at' => '2026-12-22 08:00:00', 'ended_at' => '2026-12-22 17:00:00', 'reason' => 'Forgot, confirmed by Liza'])
        ->and($log->user_id)->toBe($this->owner->id);
});

it('moves the neighbours along when a break is corrected', function () {
    $this->patchJson("/api/v1/time-records/{$this->break->id}", ['started_at' => '2026-12-21T11:45', 'ended_at' => '2026-12-21T12:45', 'reason' => 'Tapped late'])->assertOk()->assertJsonPath('hours', 1);

    expect($this->morning->fresh()->ended_at->format('H:i'))->toBe('11:45')
        ->and($this->afternoon->fresh()->started_at->format('H:i'))->toBe('12:45')
        ->and(AuditLog::query()->where('action', 'time_entry.corrected')->count())->toBe(3);
});

it('moves the shift with its first entry', function () {
    $this->patchJson("/api/v1/time-records/{$this->morning->id}", ['started_at' => '2026-12-20T22:00', 'reason' => 'Night delivery'])->assertOk()->assertJsonPath('work_date', '2026-12-20');

    expect($this->morning->shift()->sole()->started_at->format('Y-m-d H:i'))->toBe('2026-12-20 22:00');
});

it('refuses times that cannot be right and changes nothing', function (string $entry, array $times, string $field) {
    TimeShift::factory()->for($this->rey)->worked('2026-12-21 19:00:00', '2026-12-21 21:00:00')->create();

    $this->patchJson("/api/v1/time-records/{$this->{$entry}->id}", [...$times, 'reason' => 'x'])->assertUnprocessable()->assertJsonValidationErrors([$field]);

    expect(AuditLog::query()->count())->toBe(0)->and($this->{$entry}->fresh()->corrected_at)->toBeNull();
})->with([
    'ends before it starts' => ['afternoon', ['ended_at' => '2026-12-21T12:00'], 'ended_at'],
    'in the future' => ['afternoon', ['ended_at' => '2026-12-23T01:00'], 'ended_at'],
    'overlaps a later shift' => ['afternoon', ['ended_at' => '2026-12-21T19:30'], 'ended_at'],
    'swallows the entry before' => ['break', ['started_at' => '2026-12-21T07:00'], 'started_at'],
    'swallows the entry after' => ['break', ['ended_at' => '2026-12-21T18:00'], 'ended_at'],
    'longer than 16 hours' => ['morning', ['started_at' => '2026-12-20T08:00'], 'ended_at'],
]);

it('needs a change and a reason', function (array $payload, string $field) {
    $this->patchJson("/api/v1/time-records/{$this->afternoon->id}", $payload)->assertJsonValidationErrors([$field]);
})->with([
    'no reason' => [['ended_at' => '2026-12-21T18:00'], 'reason'],
    'no times' => [['reason' => 'x'], 'ended_at'],
    'not a time' => [['ended_at' => 'later', 'reason' => 'x'], 'ended_at'],
]);

it('is for people who manage time records', function (Closure $actAs) {
    $actAs();

    $this->getJson('/api/v1/time-records')->assertForbidden();
    $this->getJson('/api/v1/time-records/today')->assertForbidden();
    $this->getJson("/api/v1/time-records/{$this->afternoon->id}")->assertForbidden();
    $this->patchJson("/api/v1/time-records/{$this->afternoon->id}", ['ended_at' => '2026-12-21T18:00', 'reason' => 'x'])->assertForbidden();
})->with([
    'clerk' => fn () => actingAsClerk(),
    'the employee' => fn () => test()->actingAs(User::query()->where('name', 'Rey Mendoza')->sole()),
]);
