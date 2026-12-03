<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Role\SaveRoleRequest;
use App\Http\Resources\RoleResource;
use App\Models\Lookups\Role;
use App\Services\RoleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class RoleController extends Controller
{
    public function __construct(private RoleService $roles) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        abort_unless($request->user()->can('manage-users'), 403);

        return RoleResource::collection(Role::query()->withCount('users')->orderBy('sort_order')->get());
    }

    public function store(SaveRoleRequest $request): JsonResponse
    {
        /** @var array{code?: string|null, name: string, description?: string|null, permissions: list<string>} $data */
        $data = $request->validated();

        return (new RoleResource($this->roles->create($request->user(), $data)))->response()->setStatusCode(201);
    }

    public function update(SaveRoleRequest $request, Role $role): RoleResource
    {
        /** @var array{name?: string, description?: string|null, is_active?: bool, permissions?: list<string>} $data */
        $data = $request->validated();

        return new RoleResource($this->roles->update($request->user(), $role, $data));
    }

    public function destroy(Request $request, Role $role): Response
    {
        abort_unless($request->user()->can('manage-users'), 403);
        $this->roles->delete($request->user(), $role);

        return response()->noContent();
    }
}
