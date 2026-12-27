<?php

namespace App\Http\Controllers\TimeClock;

use App\Http\Controllers\Controller;
use App\Http\Requests\TimeClock\CorrectTimeEntryRequest;
use App\Http\Requests\TimeClock\IndexTimeRecordRequest;
use App\Http\Resources\EmployeeResource;
use App\Http\Resources\TimeEntryResource;
use App\Models\TimeEntry;
use App\Services\TimeClockService;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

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

    public function update(CorrectTimeEntryRequest $request, TimeEntry $entry): TimeEntryResource
    {
        $entry = $this->clock->correct($request->user(), $entry, $request->times(), (string) $request->validated('reason'));

        return new TimeEntryResource($entry->load(self::DETAILS));
    }
}
