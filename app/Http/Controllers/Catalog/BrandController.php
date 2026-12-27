<?php

namespace App\Http\Controllers\Catalog;

use App\Http\Controllers\Controller;
use App\Http\Requests\Brand\SaveBrandRequest;
use App\Http\Resources\BrandResource;
use App\Models\Brand;
use App\Services\BrandService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class BrandController extends Controller
{
    public function __construct(private BrandService $brands) {}

    public function index(): AnonymousResourceCollection
    {
        return BrandResource::collection(Brand::query()->with('categories')->withCount('products')->orderBy('name')->get());
    }

    public function store(SaveBrandRequest $request): JsonResponse
    {
        /** @var array{name: string, category_ids?: list<int>} $data */
        $data = $request->validated();

        return (new BrandResource($this->brands->create($request->user(), $data)))->response()->setStatusCode(201);
    }

    public function update(SaveBrandRequest $request, Brand $brand): BrandResource
    {
        /** @var array{name?: string, category_ids?: list<int>} $data */
        $data = $request->validated();

        return new BrandResource($this->brands->update($request->user(), $brand, $data));
    }

    public function destroy(Request $request, Brand $brand): Response
    {
        abort_unless($request->user()->can('manage-settings'), 403);
        $this->brands->delete($request->user(), $brand);

        return response()->noContent();
    }
}
