<?php

namespace App\Http\Controllers;

use App\Http\Requests\Authorization\StoreAuthorizationRequest;
use App\Http\Resources\OwnerAuthorizationResource;
use App\Models\Sale;
use App\Models\Store;
use App\Services\CurrentStore;
use App\Services\OwnerAuthorizationService;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

class OwnerAuthorizationController extends Controller
{
    public function __construct(private OwnerAuthorizationService $authorizations, private CurrentStore $store) {}

    public function store(StoreAuthorizationRequest $request): JsonResponse
    {
        $data = $request->validated();

        $authorization = $this->authorizations->authorizeWithPin(
            $request->user(),
            $this->storeFor($data['context']['sale_id'] ?? null),
            $data['pin'],
            $data['action'],
            $data['reason'],
            $data['context'] ?? [],
            isset($data['amount']) ? (float) $data['amount'] : null,
        );

        return (new OwnerAuthorizationResource($authorization->load('authorizer')))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    /**
     * A void or return is approved in the store of its sale, anything else in the store at the counter.
     */
    private function storeFor(?int $saleId): Store
    {
        return $saleId === null
            ? $this->store->require()
            : Sale::query()->inStores($this->store->accessibleIds())->with('store')->findOrFail($saleId)->store;
    }
}
