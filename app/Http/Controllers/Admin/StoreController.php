<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Store\SaveStoreRequest;
use App\Http\Resources\StoreResource;
use App\Models\Store;
use App\Services\StoreService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class StoreController extends Controller
{
    public function __construct(private StoreService $stores) {}

    /**
     * Open stores; closed ones too for people who manage settings.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        return StoreResource::collection(Store::query()
            ->withCount('users')
            ->unless($request->user()->can('manage-settings'), fn (Builder $query) => $query->where('is_active', true))
            ->orderBy('id')
            ->get());
    }

    public function store(SaveStoreRequest $request): JsonResponse
    {
        return (new StoreResource($this->stores->create($request->user(), $request->validated())->loadCount('users')))
            ->response()
            ->setStatusCode(201);
    }

    public function update(SaveStoreRequest $request, Store $store): StoreResource
    {
        return new StoreResource($this->stores->update($request->user(), $store, $request->validated())->loadCount('users'));
    }
}
