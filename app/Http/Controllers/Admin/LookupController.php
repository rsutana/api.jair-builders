<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Lookup\ReorderLookupRequest;
use App\Http\Requests\Lookup\SaveLookupRequest;
use App\Http\Resources\LookupResource;
use App\Models\Lookups\Lookup;
use App\Services\AuditService;
use App\Services\LookupCatalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class LookupController extends Controller
{
    public function __construct(private LookupCatalog $catalog) {}

    /**
     * Every list in one call, each with its rows and what may be edited. Who may do what is only for those who manage it.
     */
    public function index(Request $request): JsonResponse
    {
        $managesUsers = $request->user()->can('manage-users');
        $lists = [];

        foreach (LookupCatalog::LISTS as $slug => $class) {
            $lists[$slug] = [
                'rows' => LookupResource::collection($managesUsers || ! in_array($slug, LookupCatalog::MANAGED_ELSEWHERE, true) ? $class::cached()->values() : []),
                'allows_create' => $class::ALLOWS_CREATE && ! in_array($slug, LookupCatalog::MANAGED_ELSEWHERE, true),
                'extra_fields' => array_keys($class::EXTRA_FIELDS),
                'system_locked_fields' => $class::SYSTEM_LOCKED_FIELDS,
            ];
        }

        return response()->json($lists);
    }

    public function store(SaveLookupRequest $request, string $list, AuditService $audit): JsonResponse
    {
        $row = $this->catalog->create($request->user(), $list, $request->validated(), $audit);

        return (new LookupResource($row->refresh()))->response()->setStatusCode(201);
    }

    public function update(SaveLookupRequest $request, string $list, string $code, AuditService $audit): LookupResource
    {
        return new LookupResource($this->catalog->update($request->user(), $list, $this->find($list, $code), $request->validated(), $audit));
    }

    public function reorder(ReorderLookupRequest $request, string $list, AuditService $audit): AnonymousResourceCollection
    {
        return LookupResource::collection($this->catalog->reorder($request->user(), $list, $request->codes(), $audit)->values());
    }

    public function destroy(Request $request, string $list, string $code, AuditService $audit): Response
    {
        abort_unless($request->user()->can('manage-settings'), 403);
        $this->catalog->delete($request->user(), $list, $this->find($list, $code), $audit);

        return response()->noContent();
    }

    private function find(string $list, string $code): Lookup
    {
        $class = $this->catalog->classFor($list);

        return $class::query()->findOrFail($code);
    }
}
