<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\UpdateSettingsRequest;
use App\Http\Resources\StoreSettingResource;
use App\Models\Lookups\DocumentType;
use App\Models\Store;
use App\Services\AuditService;
use App\Services\CurrentStore;
use App\Services\DocumentNumberService;
use App\Services\SettingsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SettingsController extends Controller
{
    public function __construct(private SettingsService $settings) {}

    public function update(UpdateSettingsRequest $request, AuditService $audit): StoreSettingResource
    {
        $row = $this->settings->current();
        $changes = array_filter($request->validated(), fn (mixed $value, string $key): bool => $row->getAttribute($key) != $value, ARRAY_FILTER_USE_BOTH);
        $old = $row->only(array_keys($changes));

        $row->update($changes);
        $this->settings->forget();
        $log = $changes !== [] ? $audit->record($request->user(), 'settings.updated', $row, $old, $changes) : null;

        return (new StoreSettingResource($this->settings->current()))->additional(['number' => $log?->number]);
    }

    /**
     * The next number of each document, in the picked store or else the first one.
     */
    public function numbering(Request $request, DocumentNumberService $numbers, CurrentStore $current): JsonResponse
    {
        abort_unless($request->user()->can('manage-settings'), 403);

        $store = $current->single() ?? Store::query()->where('is_active', true)->orderBy('id')->firstOrFail();

        return response()->json(DocumentType::cached()->map(fn (DocumentType $type): array => [
            'type' => $type->code,
            'label' => $type->name,
            'next' => $numbers->peek($type->code, $type->is_per_store ? $store : null),
            'store' => $type->is_per_store ? $store->name : null,
        ])->values());
    }
}
