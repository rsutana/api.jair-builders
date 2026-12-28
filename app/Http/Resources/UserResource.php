<?php

namespace App\Http\Resources;

use App\Models\Lookups\Role;
use App\Models\Store;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin User
 */
class UserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $managesUsers = $request->user()?->can('manage-users') ?? false;

        return [
            'id' => $this->id,
            'name' => $this->name,
            'initials' => $this->initials(),
            'username' => $this->username,
            'email' => $this->email,
            'mobile' => $this->mobile,
            'role' => $this->role,
            'role_label' => Role::label($this->role),
            'is_active' => $this->is_active,
            'has_pin' => $this->pin !== null,
            'signs_in_with_pin' => $this->signsInWithPin(),
            'has_app_login' => $this->login_pin !== null,
            'must_change_password' => $this->must_change_password,
            'last_login_at' => $this->last_login_at?->toIso8601String(),
            // Not in everyone's own profile: people must not read the notes about themselves.
            'emergency_contact_name' => $this->when($managesUsers, fn (): ?string => $this->emergency_contact_name),
            'emergency_contact_mobile' => $this->when($managesUsers, fn (): ?string => $this->emergency_contact_mobile),
            'notes' => $this->when($managesUsers, fn (): ?string => $this->notes),
            'store_ids' => $this->whenLoaded('stores', fn (): array => $this->stores->pluck('id')->sort()->values()->all()),
            // The stores the signed-in user can pick, closed ones included for their history.
            'stores' => $this->when($request->user()?->is($this->resource) ?? false, fn (): array => Store::query()
                ->whereIn('id', $this->resource->accessibleStoreIds())
                ->orderByDesc('is_active')
                ->orderBy('id')
                ->get(['id', 'code', 'name', 'is_active'])
                ->toArray()),
            // Also true for someone who works in one of them: transfers go to the others.
            'has_several_stores' => $this->when($request->user()?->is($this->resource) ?? false, fn (): bool => Store::query()->count() > 1),
            'permissions' => $this->when($request->user()?->is($this->resource), fn (): array => $this->permissions()),
        ];
    }
}
