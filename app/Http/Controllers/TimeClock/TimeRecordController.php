<?php

namespace App\Http\Controllers\TimeClock;

use App\Http\Controllers\Controller;
use App\Http\Requests\TimeClock\CorrectTimeEntryRequest;
use App\Http\Requests\TimeClock\IndexTimeRecordRequest;
use App\Http\Resources\EmployeeResource;
use App\Http\Resources\TimeEntryResource;
use App\Models\TimeEntry;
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
    private const DETAILS = ['shift', 'user', 'corrector', 'startPunch', 'endPunch'];

    public function __construct(private TimeClockService $clock) {}

    public function index(IndexTimeRecordRequest $request): AnonymousResourceCollection
    {
        $entries = $this->clock->entries($request->period(), $request->employeeId(), $request->boolean('is_missing'))
            ->with(self::DETAILS)
            ->paginate($request->perPage())
            ->withQueryString();

        return TimeEntryResource::collection($entries)->additional(['meta' => [
            ...$this->clock->summary($request->period(), $request->employeeId()),
            'employees' => EmployeeResource::collection($this->clock->employees()),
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
            'people' => $this->clock->today()->map(fn (array $day): array => [
                ...(new EmployeeResource($day['user']))->resolve(),
                'mobile' => $day['user']->mobile,
                ...Arr::except($day, 'user'),
            ]),
        ]);
    }

    public function update(CorrectTimeEntryRequest $request, TimeEntry $entry): TimeEntryResource
    {
        $entry = $this->clock->correct($request->user(), $entry, $request->times(), (string) $request->validated('reason'));

        return new TimeEntryResource($entry->load(self::DETAILS));
    }
}
