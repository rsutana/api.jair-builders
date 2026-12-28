<?php

namespace App\Http\Controllers\TimeClock;

use App\Http\Controllers\Controller;
use App\Http\Requests\TimeClock\CorrectTimeEntryRequest;
use App\Http\Requests\TimeClock\IndexTimeRecordRequest;
use App\Http\Resources\EmployeeResource;
use App\Http\Resources\TimeEntryResource;
use App\Models\TimeEntry;
use App\Services\CurrentStore;
use App\Services\TimeClockService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;

/**
 * Everyone's time records, for the back office.
 */
class TimeRecordController extends Controller
{
    /**
     * @var list<string>
     */
    private const LISTED = ['shift.store', 'user', 'corrector'];

    /**
     * Where, with which phone and from which address was tapped: only for the entry that is opened.
     *
     * @var list<string>
     */
    private const DETAILS = [...self::LISTED, 'startPunch', 'endPunch'];

    public function __construct(private TimeClockService $clock, private CurrentStore $store) {}

    public function index(IndexTimeRecordRequest $request): AnonymousResourceCollection
    {
        $entries = $this->clock->entries($request->period(), $request->employeeId(), $this->storeIds(), $request->boolean('is_missing'))
            ->with(self::LISTED)
            ->paginate($request->perPage())
            ->withQueryString();

        return TimeEntryResource::collection($entries)->additional(['meta' => [
            ...$this->clock->summary($request->period(), $request->employeeId(), $this->storeIds()),
            'employees' => EmployeeResource::collection($this->clock->employees($this->storeIds())),
        ]]);
    }

    /**
     * Who is timed in, on break, done or not in yet today.
     */
    public function today(): JsonResponse
    {
        Gate::authorize('manage-time-records');

        return response()->json([
            'server_time' => now()->toIso8601String(),
            'people' => $this->clock->today($this->storeIds())->map(fn (array $day): array => [
                ...(new EmployeeResource($day['user']))->resolve(),
                'mobile' => $day['user']->mobile,
                ...Arr::except($day, 'user'),
            ]),
        ]);
    }

    public function show(TimeEntry $entry): TimeEntryResource
    {
        Gate::authorize('view', $entry);

        return new TimeEntryResource($entry->load(self::DETAILS));
    }

    public function update(CorrectTimeEntryRequest $request, TimeEntry $entry): TimeEntryResource
    {
        $entry = $this->clock->correct($request->user(), $entry, $request->times(), (string) $request->validated('reason'));

        return new TimeEntryResource($entry->load(self::DETAILS));
    }

    /**
     * Null for the whole company, so people without a store are listed too.
     *
     * @return list<int>|null
     */
    private function storeIds(): ?array
    {
        return $this->store->isWholeCompany() ? null : $this->store->ids();
    }
}
