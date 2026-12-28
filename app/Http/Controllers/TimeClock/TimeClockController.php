<?php

namespace App\Http\Controllers\TimeClock;

use App\Http\Controllers\Controller;
use App\Http\Requests\TimeClock\IndexTimeEntryRequest;
use App\Http\Requests\TimeClock\PunchRequest;
use App\Http\Resources\TimeEntryResource;
use App\Services\CurrentStore;
use App\Services\TimeClockService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * An employee's own time clock.
 */
class TimeClockController extends Controller
{
    public function __construct(private TimeClockService $clock, private CurrentStore $store) {}

    public function show(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('use-time-clock'), 403);

        return response()->json($this->clock->status($request->user()));
    }

    /**
     * Answers with the new status, so the page shows the next buttons at once.
     */
    public function punch(PunchRequest $request): JsonResponse
    {
        $this->clock->punch($request->user(), $this->store->require(...), (string) $request->validated('type'), $request->details());

        return response()->json($this->clock->status($request->user()), 201);
    }

    public function entries(IndexTimeEntryRequest $request): AnonymousResourceCollection
    {
        $userId = $request->user()->id;
        $entries = $this->clock->entries($request->period(), $userId)
            ->with(['shift.store', 'corrector'])
            ->paginate($request->perPage())
            ->withQueryString();

        return TimeEntryResource::collection($entries)->additional(['meta' => $this->clock->summary($request->period(), $userId)]);
    }
}
