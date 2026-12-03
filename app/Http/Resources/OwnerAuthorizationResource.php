<?php

namespace App\Http\Resources;

use App\Models\Lookups\AuthorizationAction;
use App\Models\OwnerAuthorization;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin OwnerAuthorization
 */
class OwnerAuthorizationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'number' => $this->number,
            'action' => $this->action,
            'action_label' => AuthorizationAction::label($this->action),
            'reason' => $this->reason,
            'context' => $this->context,
            'amount' => $this->amount !== null ? (float) $this->amount : null,
            'authorized_by' => $this->whenLoaded('authorizer', fn (): array => ['id' => $this->authorizer->id, 'name' => $this->authorizer->name]),
            'requested_by' => $this->whenLoaded('requester', fn (): array => ['id' => $this->requester->id, 'name' => $this->requester->name]),
            'expires_at' => $this->expires_at->toIso8601String(),
            'used_at' => $this->used_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
