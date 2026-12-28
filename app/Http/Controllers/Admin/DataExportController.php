<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\ExportStoreData;
use App\Models\DataExport;
use App\Services\AuditService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DataExportController extends Controller
{
    public function __construct(private AuditService $audit) {}

    public function index(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('manage-settings'), 403);

        return response()->json(DataExport::query()->with('user')->latest('id')->limit(10)->get()->map(fn (DataExport $export): array => [
            'id' => $export->id,
            'status' => $export->status,
            'requested_by' => $export->user->name,
            'created_at' => $export->created_at?->toIso8601String(),
            'completed_at' => $export->completed_at?->toIso8601String(),
        ]));
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('manage-settings'), 403);

        $export = DataExport::query()->create(['user_id' => $request->user()->id, 'status' => 'pending']);
        $this->audit->record($request->user(), 'export.requested', $export);
        ExportStoreData::dispatch($export);

        return response()->json(['id' => $export->id, 'status' => $export->refresh()->status], 202);
    }

    public function download(Request $request, DataExport $export): StreamedResponse
    {
        abort_unless($request->user()->can('manage-settings'), 403);
        abort_unless($export->status === 'done' && $export->path !== null, 404);

        $this->audit->record($request->user(), 'export.downloaded', $export);

        return Storage::disk('local')->download($export->path);
    }
}
