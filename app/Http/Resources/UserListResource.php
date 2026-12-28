<?php

namespace App\Http\Resources;

use App\Models\Lookups\Role;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A line of Users. Notes and emergency contacts only leave the server for the one that is opened (`GET /users/{id}`).
 *
 * @mixin User
 */
class UserListResource extends JsonResource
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
            'mobile' => $this->mobile,
            'role' => $this->role,
            'role_label' => Role::label($this->role),
            'is_active' => $this->is_active,
            'signs_in_with_pin' => $this->signsInWithPin(),
            'has_app_login' => $this->login_pin !== null,
            'last_login_at' => $this->last_login_at?->toIso8601String(),
            'store_ids' => $this->stores->pluck('id')->sort()->values()->all(),
        ];
    }
}
