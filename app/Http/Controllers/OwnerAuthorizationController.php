<?php

namespace App\Http\Controllers;

use App\Enums\AuthorizationAction;
use App\Http\Requests\Authorization\StoreAuthorizationRequest;
use App\Http\Resources\OwnerAuthorizationResource;
use App\Services\OwnerAuthorizationService;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

class OwnerAuthorizationController extends Controller
{
    public function __construct(private OwnerAuthorizationService $authorizations) {}

    public function store(StoreAuthorizationRequest $request): JsonResponse
    {
        $data = $request->validated();

        $authorization = $this->authorizations->authorizeWithPin(
            $request->user(),
            $data['pin'],
            AuthorizationAction::from($data['action']),
            $data['reason'],
            $data['context'] ?? [],
            isset($data['amount']) ? (float) $data['amount'] : null,
        );

        return (new OwnerAuthorizationResource($authorization->load('authorizer')))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }
}
