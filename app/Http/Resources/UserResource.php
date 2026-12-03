<?php

namespace App\Http\Resources;

use App\Models\Lookups\Role;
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
        return [
            'id' => $this->id,
            'name' => $this->name,
            'initials' => $this->initials(),
            'username' => $this->username,
            'email' => $this->email,
            'role' => $this->role,
            'role_label' => Role::label($this->role),
            'is_active' => $this->is_active,
            'has_pin' => $this->pin !== null,
            'must_change_password' => $this->must_change_password,
            'last_login_at' => $this->last_login_at?->toIso8601String(),
            'permissions' => $this->when($request->user()?->is($this->resource), fn (): array => $this->permissions()),
        ];
    }
}
