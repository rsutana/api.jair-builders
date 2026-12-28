<?php

namespace App\Http\Controllers\Reports;

use App\Http\Controllers\Controller;
use App\Http\Requests\Report\ShowReportRequest;
use App\Services\CurrentStore;
use App\Services\ReportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class ReportController extends Controller
{
    public function __construct(private ReportService $reports, private CurrentStore $store) {}

    public function index(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('view-reports'), 403);

        return response()->json($this->reports->library($request->user()->can('view-cost')));
    }

    public function show(ShowReportRequest $request, string $report): Response
    {
        $built = $this->reports->build($report, $this->store->ids(), $request->user()->can('view-cost'), $request->validated('period') ?? 'week', $request->validated('from'), $request->validated('to'));

        $store = $this->store->label();

        if ($request->validated('format') === 'csv') {
            return response($this->reports->toCsv($built), 200, [
                'Content-Type' => 'text/csv; charset=UTF-8',
                'Content-Disposition' => 'attachment; filename="'.$report.($store === null ? '' : '-'.Str::slug($store)).'-'.now()->format('Ymd').'.csv"',
            ]);
        }

        return response()->json([...$built, 'store' => $store]);
    }
}
