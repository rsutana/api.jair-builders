<?php

namespace App\Http\Controllers\Reports;

use App\Http\Controllers\Controller;
use App\Services\CurrentStore;
use App\Services\DashboardService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function __construct(private DashboardService $dashboard, private CurrentStore $store) {}

    public function show(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('view-reports'), 403);
        $range = in_array($request->query('range'), ['today', 'week', 'mtd'], true) ? (string) $request->query('range') : 'today';

        return response()->json($this->dashboard->summary($range, $this->store->ids(), $request->user()->can('view-cost')));
    }

    public function navCounts(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('view-reports'), 403);

        return response()->json($this->dashboard->navCounts($this->store->ids()));
    }
}
