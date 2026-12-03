<?php

namespace App\Http\Controllers\Reports;

use App\Http\Controllers\Controller;
use App\Http\Requests\Report\ShowReportRequest;
use App\Services\ReportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ReportController extends Controller
{
    public function __construct(private ReportService $reports) {}

    public function index(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('view-reports'), 403);

        return response()->json(array_map(
            fn (string $key, array $meta): array => ['key' => $key, ...$meta],
            array_keys(ReportService::LIBRARY),
            ReportService::LIBRARY,
        ));
    }

    public function show(ShowReportRequest $request, string $report): Response
    {
        $built = $this->reports->build($report, $request->validated('period') ?? 'week', $request->validated('from'), $request->validated('to'));

        if ($request->validated('format') === 'csv') {
            return response($this->reports->toCsv($built), 200, [
                'Content-Type' => 'text/csv; charset=UTF-8',
                'Content-Disposition' => 'attachment; filename="'.$report.'-'.now()->format('Ymd').'.csv"',
            ]);
        }

        return response()->json($built);
    }
}
