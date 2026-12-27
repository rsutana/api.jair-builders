<?php

use App\Models\TimeEntry;
use App\Models\TimePunch;
use App\Models\TimeShift;

function punchAt(string $time, string $type, array $details = [])
{
    test()->travelTo($time);

    return test()->postJson('/api/v1/time-clock/punches', ['type' => $type, 'latitude' => 14.5995, 'longitude' => 120.9842, 'accuracy_m' => 18.4, ...$details]);
}

beforeEach(function () {
    seedStore();
    $this->employee = actingAsEmployee();
});

it('goes from time in to break to time out, with the buttons that fit each state', function () {
    $this->travelTo('2026-12-21 08:00:00');
    $this->getJson('/api/v1/time-clock')->assertOk()->assertJsonPath('state', 'out')->assertJsonPath('actions', ['time_in']);

    punchAt('2026-12-21 08:00:00', 'time_in')->assertCreated()->assertJsonPath('state', 'working')->assertJsonPath('actions', ['break_start', 'time_out']);
    punchAt('2026-12-21 12:00:00', 'break_start')->assertCreated()->assertJsonPath('state', 'on_break')->assertJsonPath('actions', ['break_end', 'time_out']);
    punchAt('2026-12-21 12:30:00', 'break_end')->assertCreated()->assertJsonPath('state', 'working');
    punchAt('2026-12-21 17:00:00', 'time_out')->assertCreated()
        ->assertJsonPath('state', 'out')
        ->assertJsonPath('week.0', ['date' => '2026-12-21', 'first_in' => '2026-12-21T08:00:00+08:00', 'last_out' => '2026-12-21T17:00:00+08:00', 'hours' => 8.5, 'break_hours' => 0.5, 'state' => 'closed']);

    $this->getJson('/api/v1/time-clock/entries')
        ->assertJsonPath('data.*.type', ['work', 'break', 'work'])
        ->assertJsonPath('data.*.hours', [4.5, 0.5, 4])
        ->assertJsonPath('meta.total_hours', 8.5)
        ->assertJsonPath('meta.break_hours', 0.5);
});

it('can time out during a break', function () {
    punchAt('2026-12-21 08:00:00', 'time_in')->assertCreated();
    punchAt('2026-12-21 12:00:00', 'break_start')->assertCreated();
    punchAt('2026-12-21 12:30:00', 'time_out')->assertCreated()->assertJsonPath('state', 'out');

    expect(TimeShift::query()->sole()->ended_at->format('H:i'))->toBe('12:30');
});

it('refuses a tap that does not fit the state', function (array $before, string $type) {
    foreach ($before as $index => $earlier) {
        punchAt('2026-12-21 0'.(6 + $index).':00:00', $earlier)->assertCreated();
    }

    punchAt('2026-12-21 10:00:00', $type)->assertUnprocessable();
    expect(TimePunch::query()->count())->toBe(count($before));
})->with([
    'break before time in' => [[], 'break_start'],
    'time out before time in' => [[], 'time_out'],
    'time in twice' => [['time_in'], 'time_in'],
    'end a break that never started' => [['time_in'], 'break_end'],
    'break during a break' => [['time_in', 'break_start'], 'break_start'],
    'time in during a break' => [['time_in', 'break_start'], 'time_in'],
]);

it('refuses a tap without a location', function (string $missing) {
    punchAt('2026-12-21 08:00:00', 'time_in', [$missing => null])->assertJsonValidationErrors([$missing]);
    expect(TimeShift::query()->count())->toBe(0);
})->with(['latitude', 'longitude', 'accuracy_m']);

it('keeps where, when and on what phone the tap happened', function () {
    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])->withHeader('User-Agent', 'Mozilla/5.0 (Linux; Android 16)');
    punchAt('2026-12-21 08:00:00', 'time_in', ['device_id' => 'abc', 'device_model' => 'SM-A546E', 'platform' => 'Android', 'device_time' => '2026-12-21T00:03:00.000Z', 'ip_address' => '1.1.1.1'])->assertCreated();

    $punch = TimePunch::query()->sole();
    expect($punch->only(['user_id', 'ip_address', 'latitude', 'longitude', 'location_accuracy_m', 'device_id', 'device_model', 'platform', 'user_agent']))->toBe([
        'user_id' => $this->employee->id, 'ip_address' => '203.0.113.9', 'latitude' => 14.5995, 'longitude' => 120.9842, 'location_accuracy_m' => 18,
        'device_id' => 'abc', 'device_model' => 'SM-A546E', 'platform' => 'Android', 'user_agent' => 'Mozilla/5.0 (Linux; Android 16)',
    ])
        ->and($punch->punched_at->format('H:i'))->toBe('08:00')
        ->and($punch->device_time->format('Y-m-d H:i'))->toBe('2026-12-21 08:03');
});

it('keeps a shift past midnight on the day it started', function () {
    punchAt('2026-12-21 21:17:00', 'time_in')->assertCreated();
    punchAt('2026-12-22 00:58:00', 'time_out')->assertCreated();

    $this->getJson('/api/v1/time-clock/entries')->assertJsonPath('data.*.work_date', ['2026-12-21'])->assertJsonPath('data.0.hours', 3.68);
});

it('flags a forgotten time out after 16 hours and starts afresh', function () {
    punchAt('2026-12-21 08:00:00', 'time_in')->assertCreated();
    punchAt('2026-12-21 12:00:00', 'break_start')->assertCreated();
    punchAt('2026-12-21 12:30:00', 'break_end')->assertCreated();

    $this->travelTo('2026-12-21 23:59:00');
    $this->getJson('/api/v1/time-clock')->assertJsonPath('state', 'working');

    punchAt('2026-12-22 08:00:00', 'time_in')->assertCreated()
        ->assertJsonPath('week.1.state', 'missing_time_out')
        ->assertJsonPath('week.1.hours', 4)
        ->assertJsonPath('week.1.last_out', null);

    $this->getJson('/api/v1/time-clock/entries')
        ->assertJsonPath('data.0.state', 'running')
        ->assertJsonPath('data.1.state', 'missing_time_out')
        ->assertJsonPath('data.1.hours', null)
        ->assertJsonPath('meta.total_hours', 4)
        ->assertJsonPath('meta.missing_count', 1);
});

it('adds up the rounded hours, as the rows show them', function () {
    foreach (['2026-12-21', '2026-12-22', '2026-12-23'] as $day) {
        TimeShift::factory()->for($this->employee)->worked("{$day} 08:00:00", "{$day} 08:20:00")->create();
    }
    $this->travelTo('2026-12-23 18:00:00');

    $this->getJson('/api/v1/time-clock/entries')->assertJsonPath('data.*.hours', [0.33, 0.33, 0.33])->assertJsonPath('meta.total_hours', 0.99);
});

it('covers the days each period names', function (string $today, string $period, string $from, string $to) {
    $this->travelTo("{$today} 10:00:00");

    $this->getJson("/api/v1/time-clock/entries?period={$period}")->assertOk()->assertJsonPath('meta.first_day', $from)->assertJsonPath('meta.last_day', $to);
})->with([
    'last 7 days' => ['2026-12-27', 'last_7_days', '2026-12-21', '2026-12-27'],
    'first half, last day' => ['2026-12-15', 'pay_period', '2026-12-01', '2026-12-15'],
    'second half, first day' => ['2026-12-16', 'pay_period', '2026-12-16', '2026-12-31'],
    'second half of February' => ['2027-02-20', 'pay_period', '2027-02-16', '2027-02-28'],
    'this month' => ['2026-12-27', 'this_month', '2026-12-01', '2026-12-31'],
    'last month, seen from the 31st' => ['2026-12-31', 'last_month', '2026-11-01', '2026-11-30'],
]);

it('includes both ends of a custom range', function () {
    foreach (['2026-12-01', '2026-12-02', '2026-12-05', '2026-12-06'] as $day) {
        TimeShift::factory()->for($this->employee)->worked("{$day} 08:00:00", "{$day} 09:00:00")->create();
    }

    $this->getJson('/api/v1/time-clock/entries?period=custom&from=2026-12-02&to=2026-12-05')->assertJsonPath('data.*.work_date', ['2026-12-05', '2026-12-02']);
});

it('refuses an impossible range', function (string $query, string $field) {
    $this->getJson("/api/v1/time-clock/entries?{$query}")->assertJsonValidationErrors([$field]);
})->with([
    'no dates' => ['period=custom', 'from'],
    'backwards' => ['period=custom&from=2026-12-05&to=2026-12-01', 'to'],
    'years' => ['period=custom&from=2020-01-01&to=2026-12-01', 'to'],
    'unknown name' => ['period=decade', 'period'],
]);

it('shows employees only their own entries, without the tracking data', function () {
    TimeShift::factory()->worked('2026-12-21 08:00:00', '2026-12-21 17:00:00')->create();
    TimeShift::factory()->for($this->employee)->worked('2026-12-21 09:00:00', '2026-12-21 10:00:00')->create();
    $this->travelTo('2026-12-21 18:00:00');

    $this->getJson('/api/v1/time-clock/entries')
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('meta.total_hours', 1)
        ->assertJsonMissingPath('data.0.start_punch')
        ->assertJsonMissingPath('data.0.employee');
});

it('is for people with the time clock permission', function () {
    actingAsClerk();

    $this->getJson('/api/v1/time-clock')->assertForbidden();
    $this->getJson('/api/v1/time-clock/entries')->assertForbidden();
    punchAt('2026-12-21 08:00:00', 'time_in')->assertForbidden();
    expect(TimeEntry::query()->count())->toBe(0);
});
