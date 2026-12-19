<?php

namespace App\Http\Controllers\Catalog;

use App\Http\Controllers\Controller;
use App\Http\Requests\Category\SaveCategoryRequest;
use App\Http\Resources\CategoryResource;
use App\Models\Category;
use App\Services\CategoryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class CategoryController extends Controller
{
    public function __construct(private CategoryService $categories) {}

    public function index(): AnonymousResourceCollection
    {
        return CategoryResource::collection(Category::query()->withCount('products')->orderBy('sort_order')->orderBy('name')->get());
    }

    public function store(SaveCategoryRequest $request): JsonResponse
    {
        /** @var array{name: string, icon?: string|null, sort_order?: int|null} $data */
        $data = $request->validated();

        return (new CategoryResource($this->categories->create($request->user(), $data)))->response()->setStatusCode(201);
    }

    public function update(SaveCategoryRequest $request, Category $category): CategoryResource
    {
        /** @var array{name?: string, icon?: string|null, sort_order?: int|null} $data */
        $data = $request->validated();

        return new CategoryResource($this->categories->update($request->user(), $category, $data));
    }

    public function destroy(Request $request, Category $category): Response
    {
        abort_unless($request->user()->can('manage-settings'), 403);
        $this->categories->delete($request->user(), $category);

        return response()->noContent();
    }
}
