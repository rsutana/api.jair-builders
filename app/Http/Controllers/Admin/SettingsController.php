<?php

namespace App\Http\Controllers\Admin;

use App\Enums\DocumentType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\UpdateSettingsRequest;
use App\Http\Resources\StoreSettingResource;
use App\Services\AuditService;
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
        $old = array_map(fn (mixed $value): mixed => $value instanceof \BackedEnum ? $value->value : $value, $row->only(array_keys($changes)));

        $row->update($changes);
        $this->settings->forget();
        $log = $changes !== [] ? $audit->record($request->user(), 'settings.updated', $row, $old, $changes) : null;

        return (new StoreSettingResource($this->settings->current()))->additional(['number' => $log?->number]);
    }

    public function numbering(Request $request, DocumentNumberService $numbers): JsonResponse
    {
        abort_unless($request->user()->can('manage-settings'), 403);

        return response()->json(array_map(fn (DocumentType $type): array => [
            'type' => $type->value,
            'label' => $type->label(),
            'next' => $numbers->peek($type),
        ], DocumentType::cases()));
    }
}
