<?php

namespace App\Services;

use App\Data\TimePeriod;
use App\Exceptions\BusinessRuleException;
use App\Models\Lookups\TimeEntryType;
use App\Models\Lookups\TimePunchType;
use App\Models\Store;
use App\Models\TimeEntry;
use App\Models\TimePunch;
use App\Models\TimeShift;
use App\Models\User;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Employee time clock: what may be tapped now, the punches themselves, the reports and the Owner's corrections.
 */
class TimeClockService
{
    public const OUT = 'out';

    public const WORKING = 'working';

    public const ON_BREAK = 'on_break';

    /** States of the board of today, next to working and on break. */
    public const DONE = 'done';

    public const NOT_IN = 'not_in';

    /**
     * Longest entry a correction may make, to catch a wrong date.
     */
    private const MAX_ENTRY_HOURS = TimeShift::MAX_HOURS;

    public function __construct(private AuditService $audit) {}

    /**
     * @return array{state: string, since: string|null, shift_started_at: string|null, actions: list<string>, store: array{id: int, name: string}|null, server_time: string, week: list<array<string, mixed>>}
     */
    public function status(User $user): array
    {
        $shift = $this->currentShift($user);
        $entry = $this->openEntry($shift);
        $state = $this->state($entry);

        return [
            'state' => $state,
            'since' => $entry?->started_at->toIso8601String(),
            'shift_started_at' => $shift?->started_at->toIso8601String(),
            'actions' => $this->allowedPunches($state),
            'store' => $shift === null ? null : ['id' => $shift->store->id, 'name' => $shift->store->name],
            'server_time' => now()->toIso8601String(),
            'week' => $this->week($user),
        ];
    }

    /**
     * Record one tap. The user row is locked, so two quick taps can't both count. The store is asked for only
     * at time in; the rest of the shift stays there.
     *
     * @param  Closure(): Store  $storeToStart
     * @param  array{ip_address: string|null, latitude: float, longitude: float, location_accuracy_m: int|null, device_id: string|null, device_model: string|null, platform: string|null, user_agent: string|null, device_time: CarbonImmutable|null}  $details
     */
    public function punch(User $user, Closure $storeToStart, string $type, array $details): TimePunch
    {
        return DB::transaction(function () use ($user, $storeToStart, $type, $details): TimePunch {
            User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();

            $shift = $this->currentShift($user);
            $entry = $this->openEntry($shift);
            $state = $this->state($entry);

            if (! in_array($type, $this->allowedPunches($state), true)) {
                throw new BusinessRuleException($this->refusal($state));
            }

            $now = CarbonImmutable::now()->startOfSecond();
            $shift ??= TimeShift::query()->create([
                'user_id' => $user->id,
                'store_id' => $storeToStart()->id,
                'work_date' => $now->toDateString(),
                'started_at' => $now,
            ]);
            $punch = TimePunch::query()->create([
                ...$details,
                'time_shift_id' => $shift->id,
                'user_id' => $user->id,
                'type' => $type,
                'punched_at' => $now,
            ]);
            $entry?->update(['ended_at' => $now, 'end_punch_id' => $punch->id]);

            if ($type === TimePunchType::TIME_OUT) {
                $shift->update(['ended_at' => $now]);
            } else {
                TimeEntry::query()->create([
                    'time_shift_id' => $shift->id,
                    'user_id' => $user->id,
                    'type' => $type === TimePunchType::BREAK_START ? TimeEntryType::BREAK : TimeEntryType::WORK,
                    'started_at' => $now,
                    'start_punch_id' => $punch->id,
                ]);
            }

            return $punch;
        });
    }

    /**
     * Entries of a period, the latest day first and the latest entry first within a day.
     *
     * @param  list<int>|null  $storeIds  null: wherever they worked
     * @return Builder<TimeEntry>
     */
    public function entries(TimePeriod $period, ?int $userId = null, ?array $storeIds = null, bool $isMissingOnly = false): Builder
    {
        return TimeEntry::query()
            ->select('time_entries.*')
            ->join('time_shifts', 'time_shifts.id', '=', 'time_entries.time_shift_id')
            ->join('users', 'users.id', '=', 'time_entries.user_id')
            ->where('time_shifts.work_date', '>=', $period->from->toDateString())
            ->where('time_shifts.work_date', '<', $period->to->addDay()->toDateString())
            ->when($userId, fn (Builder $query, int $id) => $query->where('time_entries.user_id', $id))
            ->when($storeIds !== null, fn (Builder $query) => $query->whereIn('time_shifts.store_id', $storeIds))
            ->when($isMissingOnly, fn (Builder $query) => $this->whereMissingTimeOut($query))
            ->orderByDesc('time_shifts.work_date')
            ->orderBy('users.name')
            ->orderBy('time_entries.user_id')
            ->orderByDesc('time_entries.started_at')
            ->orderByDesc('time_entries.id');
    }

    /**
     * Figures shown above the list, for the whole period and not only the page.
     *
     * @param  list<int>|null  $storeIds
     * @return array{first_day: string, last_day: string, total_hours: float, break_hours: float, missing_count: int}
     */
    public function summary(TimePeriod $period, ?int $userId = null, ?array $storeIds = null): array
    {
        $entries = $this->entries($period, $userId, $storeIds)->get();

        return [
            'first_day' => $period->from->toDateString(),
            'last_day' => $period->to->toDateString(),
            'total_hours' => $this->workedHours($entries),
            'break_hours' => $this->breakHours($entries),
            'missing_count' => $this->whereMissingTimeOut($this->entries($period, $userId, $storeIds))->count(),
        ];
    }

    /**
     * Where everyone is today: each person who can use the time clock, or did today, in one state.
     * A shift that is still running counts as well when it started yesterday. Of some stores only: the people
     * who work there, without those who are in another store today.
     *
     * @param  list<int>|null  $storeIds  null: the whole company
     * @return Collection<int, array{user: User, store: string|null, state: string, since: string|null, first_in: string|null, last_out: string|null, hours: float}>
     */
    public function today(?array $storeIds = null): Collection
    {
        $today = CarbonImmutable::today()->toDateString();
        $allShifts = TimeShift::query()
            ->where(fn (Builder $query) => $query
                ->where(fn (Builder $day) => $day->where('work_date', '>=', $today)->where('work_date', '<', CarbonImmutable::tomorrow()->toDateString()))
                ->orWhere(fn (Builder $open) => $open->whereNull('ended_at')->where('started_at', '>', TimeShift::forgottenBefore())))
            ->with(['entries', 'store'])
            ->orderBy('started_at')
            ->orderBy('id')
            ->get();
        $shifts = $allShifts->filter(fn (TimeShift $shift): bool => $storeIds === null || in_array($shift->store_id, $storeIds, true))->groupBy('user_id');

        return User::query()
            ->where(fn (Builder $query) => $query
                ->when($storeIds !== null, fn (Builder $here) => $here
                    ->whereHas('stores', fn (Builder $store) => $store->whereIn('stores.id', $storeIds))
                    ->whereNotIn('id', $allShifts->pluck('user_id')->diff($shifts->keys())))
                ->where('is_active', true)
                ->whereNotNull('login_pin')
                ->whereHas('roleRecord', fn (Builder $role) => $role->where('is_app_login', true)))
            ->orWhereIn('id', $shifts->keys())
            ->orderBy('name')
            ->orderBy('id')
            ->get()
            ->toBase()
            ->map(fn (User $user): array => ['user' => $user, 'store' => $shifts->get($user->id)?->last()?->store->name, ...$this->dayOf($shifts->get($user->id) ?? new Collection)]);
    }

    /**
     * People the time records can be filtered by: everyone who may use the app and anyone with records.
     *
     * @param  list<int>|null  $storeIds  null: the whole company
     * @return Collection<int, User>
     */
    public function employees(?array $storeIds = null): Collection
    {
        return User::query()
            ->where(fn (Builder $query) => $query
                ->whereHas('roleRecord', fn (Builder $role) => $role->where('is_app_login', true))
                ->when($storeIds !== null, fn (Builder $here) => $here->whereHas('stores', fn (Builder $store) => $store->whereIn('stores.id', $storeIds))))
            ->orWhereIn('id', TimeShift::query()->when($storeIds !== null, fn (Builder $query) => $query->whereIn('store_id', $storeIds))->select('user_id'))
            ->orderBy('name')
            ->get();
    }

    /**
     * Change when an entry started or ended. The entry before or after it moves along when the two
     * touch, so a day keeps no gaps; every changed entry is audited with its old times.
     *
     * @param  array{started_at?: CarbonImmutable, ended_at?: CarbonImmutable}  $times
     */
    public function correct(User $actor, TimeEntry $entry, array $times, string $reason): TimeEntry
    {
        return DB::transaction(function () use ($actor, $entry, $times, $reason): TimeEntry {
            User::query()->whereKey($entry->user_id)->lockForUpdate()->firstOrFail();
            $entry->refresh();

            $start = $times['started_at'] ?? $entry->started_at;
            $end = $times['ended_at'] ?? $entry->ended_at;
            $this->ensureTimesMakeSense($start, $end);

            $siblings = TimeEntry::query()->where('time_shift_id', $entry->time_shift_id)->whereKeyNot($entry->id)->orderBy('started_at')->orderBy('id')->get();
            $before = $siblings->last(fn (TimeEntry $other): bool => $other->id < $entry->id && $other->ended_at?->equalTo($entry->started_at) === true);
            $after = $entry->ended_at === null ? null : $siblings->first(fn (TimeEntry $other): bool => $other->id > $entry->id && $other->started_at->equalTo($entry->ended_at));

            if ($before !== null && $start->lessThan($before->started_at)) {
                throw $this->refuse('started_at', 'This is before the entry above it started. Correct that one first.');
            }

            if ($after !== null && $end !== null && $end->greaterThan($after->ended_at ?? CarbonImmutable::now())) {
                throw $this->refuse('ended_at', 'This is after the next entry ended. Correct that one first.');
            }

            $this->ensureNoOverlap($entry, $start, $end, array_values(array_filter([$entry->id, $before?->id, $after?->id])));

            $this->applyCorrection($actor, $entry, ['started_at' => $start, 'ended_at' => $end], $reason);

            if ($before !== null) {
                $this->applyCorrection($actor, $before, ['ended_at' => $start], $reason);
            }

            if ($after !== null) {
                $this->applyCorrection($actor, $after, ['started_at' => $end], $reason);
            }

            $this->syncShift($entry->time_shift_id);

            return $entry->refresh();
        });
    }

    /**
     * @param  Collection<int, TimeShift>  $shifts  of one person, in order
     * @return array{state: string, since: string|null, first_in: string|null, last_out: string|null, hours: float}
     */
    private function dayOf(Collection $shifts): array
    {
        $last = $shifts->last();
        $isRunning = $last !== null && $last->ended_at === null && ! $last->isMissingTimeOut();
        $entry = $isRunning ? $last->entries->whereNull('ended_at')->last() : null;

        return [
            'state' => match (true) {
                $last === null => self::NOT_IN,
                $isRunning => $this->state($entry),
                default => self::DONE,
            },
            'since' => $entry?->started_at->toIso8601String(),
            'first_in' => $shifts->first()?->started_at->toIso8601String(),
            'last_out' => $last?->ended_at?->toIso8601String(),
            'hours' => $this->workedHours($shifts->flatMap(fn (TimeShift $shift) => $shift->entries)),
        ];
    }

    /**
     * The last 7 days, today first, with one line per day.
     *
     * @return list<array{date: string, first_in: string|null, last_out: string|null, hours: float, break_hours: float, state: string}>
     */
    private function week(User $user): array
    {
        $period = TimePeriod::named('last_7_days');
        $byDate = $this->entries($period, $user->id)->with('shift')->get()
            ->groupBy(fn (TimeEntry $entry): string => (string) $entry->shift?->work_date->toDateString());

        return array_map(function (int $back) use ($period, $byDate): array {
            $date = $period->to->subDays($back)->toDateString();
            /** @var Collection<int, TimeEntry> $entries */
            $entries = $byDate->get($date, new Collection);
            $states = $entries->map(fn (TimeEntry $entry): string => $entry->state());
            $state = match (true) {
                $entries->isEmpty() => 'none',
                $states->contains(TimeEntry::RUNNING) => TimeEntry::RUNNING,
                $states->contains(TimeEntry::MISSING_TIME_OUT) => TimeEntry::MISSING_TIME_OUT,
                default => TimeEntry::CLOSED,
            };

            return [
                'date' => $date,
                'first_in' => $entries->last()?->started_at->toIso8601String(),
                'last_out' => $state === TimeEntry::CLOSED ? $entries->max('ended_at')?->toIso8601String() : null,
                'hours' => $this->workedHours($entries),
                'break_hours' => $this->breakHours($entries),
                'state' => $state,
            ];
        }, range(0, 6));
    }

    /**
     * The open shift, unless it is so old that the time out was forgotten.
     */
    private function currentShift(User $user): ?TimeShift
    {
        return TimeShift::query()
            ->where('user_id', $user->id)
            ->whereNull('ended_at')
            ->where('started_at', '>', TimeShift::forgottenBefore())
            ->latest('started_at')
            ->latest('id')
            ->first();
    }

    private function openEntry(?TimeShift $shift): ?TimeEntry
    {
        return $shift?->entries()->whereNull('ended_at')->latest('id')->first();
    }

    private function state(?TimeEntry $entry): string
    {
        return match ($entry?->type) {
            null => self::OUT,
            TimeEntryType::BREAK => self::ON_BREAK,
            default => self::WORKING,
        };
    }

    /**
     * @return list<string>
     */
    private function allowedPunches(string $state): array
    {
        return match ($state) {
            self::WORKING => [TimePunchType::BREAK_START, TimePunchType::TIME_OUT],
            self::ON_BREAK => [TimePunchType::BREAK_END, TimePunchType::TIME_OUT],
            default => [TimePunchType::TIME_IN],
        };
    }

    private function refusal(string $state): string
    {
        return match ($state) {
            self::WORKING => 'You are already timed in.',
            self::ON_BREAK => 'You are on break. End the break or time out.',
            default => 'You are not timed in.',
        };
    }

    /**
     * @param  Builder<TimeEntry>  $query
     * @return Builder<TimeEntry>
     */
    private function whereMissingTimeOut(Builder $query): Builder
    {
        return $query->whereNull('time_entries.ended_at')->where('time_shifts.started_at', '<=', TimeShift::forgottenBefore());
    }

    /**
     * @param  Collection<int, TimeEntry>  $entries
     */
    private function workedHours(Collection $entries): float
    {
        return round((float) $entries->sum(fn (TimeEntry $entry): float => $entry->countedHours()), 2);
    }

    /**
     * @param  Collection<int, TimeEntry>  $entries
     */
    private function breakHours(Collection $entries): float
    {
        return round((float) $entries->sum(fn (TimeEntry $entry): float => (float) $entry->hours() - $entry->countedHours()), 2);
    }

    private function ensureTimesMakeSense(CarbonImmutable $start, ?CarbonImmutable $end): void
    {
        if ($start->isFuture()) {
            throw $this->refuse('started_at', 'This time has not come yet.');
        }

        if ($end === null) {
            return;
        }

        if ($end->isFuture()) {
            throw $this->refuse('ended_at', 'This time has not come yet.');
        }

        if ($end->lessThanOrEqualTo($start)) {
            throw $this->refuse('ended_at', 'The end must be after the start.');
        }

        if ($start->diffInHours($end) > self::MAX_ENTRY_HOURS) {
            throw $this->refuse('ended_at', 'That is longer than '.self::MAX_ENTRY_HOURS.' hours. Check the date.');
        }
    }

    /**
     * @param  list<int>  $ignoredIds
     */
    private function ensureNoOverlap(TimeEntry $entry, CarbonImmutable $start, ?CarbonImmutable $end, array $ignoredIds): void
    {
        $overlaps = TimeEntry::query()
            ->where('user_id', $entry->user_id)
            ->whereKeyNot($ignoredIds)
            ->where('started_at', '<', $end ?? CarbonImmutable::now())
            ->where(fn (Builder $query) => $query
                ->where('ended_at', '>', $start)
                ->orWhere(fn (Builder $open) => $open->whereNull('ended_at')->where('started_at', '>=', $start)))
            ->exists();

        if ($overlaps) {
            throw $this->refuse($end === null ? 'started_at' : 'ended_at', 'This overlaps another entry of the same employee.');
        }
    }

    /**
     * @param  array{started_at?: CarbonImmutable, ended_at?: CarbonImmutable|null}  $times
     */
    private function applyCorrection(User $actor, TimeEntry $entry, array $times, string $reason): void
    {
        $entry->fill($times);

        if (! $entry->isDirty()) {
            return;
        }

        $format = fn (?CarbonImmutable $time): ?string => $time?->format('Y-m-d H:i:s');
        $old = ['started_at' => $format($entry->getOriginal('started_at')), 'ended_at' => $format($entry->getOriginal('ended_at'))];
        $entry->fill(['corrected_by' => $actor->id, 'corrected_at' => now(), 'correction_reason' => $reason])->save();
        $this->audit->record($actor, 'time_entry.corrected', $entry, $old, [
            'started_at' => $format($entry->started_at),
            'ended_at' => $format($entry->ended_at),
            'reason' => $reason,
        ]);
    }

    /**
     * A shift starts and ends with its entries; it stays open while one of them is.
     */
    private function syncShift(int $shiftId): void
    {
        $shift = TimeShift::query()->with('entries')->findOrFail($shiftId);
        $first = $shift->entries->sortBy('started_at')->firstOrFail();
        $isOpen = $shift->entries->contains(fn (TimeEntry $entry): bool => $entry->ended_at === null);

        $shift->update([
            'work_date' => $first->started_at->toDateString(),
            'started_at' => $first->started_at,
            'ended_at' => $isOpen ? null : $shift->entries->max('ended_at'),
        ]);
    }

    private function refuse(string $field, string $message): BusinessRuleException
    {
        return new BusinessRuleException($message, [$field => [$message]]);
    }
}
