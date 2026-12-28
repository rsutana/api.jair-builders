<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\User\SetPinRequest;
use App\Http\Requests\User\StoreUserRequest;
use App\Http\Requests\User\UpdateUserRequest;
use App\Http\Resources\UserListResource;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\UserService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class UserController extends Controller
{
    public function __construct(private UserService $users) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        abort_unless($request->user()->can('manage-users'), 403);

        return UserListResource::collection(User::query()->with('stores:id')->orderByDesc('is_active')->orderBy('role')->orderBy('name')->get());
    }

    public function show(Request $request, User $user): UserResource
    {
        abort_unless($request->user()->can('manage-users'), 403);

        return new UserResource($user->load('stores'));
    }

    /**
     * The temporary password is shown once, here, and never again.
     */
    public function store(StoreUserRequest $request): JsonResponse
    {
        $result = $this->users->create($request->user(), $request->userData());

        return (new UserResource($result['user']->load('stores')))
            ->additional(['temporary_password' => $result['temporary_password']])
            ->response()
            ->setStatusCode(201);
    }

    public function update(UpdateUserRequest $request, User $user): UserResource
    {
        return new UserResource($this->users->update($request->user(), $user, $request->validated())->load('stores'));
    }

    public function resetPassword(Request $request, User $user): JsonResponse
    {
        abort_unless($request->user()->can('manage-users'), 403);

        return response()->json(['temporary_password' => $this->users->resetPassword($request->user(), $user)]);
    }

    public function setPin(SetPinRequest $request, User $user): Response
    {
        $this->users->setPin($request->user(), $user, (string) $request->validated('pin'));

        return response()->noContent();
    }
}
