<?php

namespace App\Http\Resources;

use App\Models\Lookups\Role;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Role
 */
class RoleResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'code' => $this->code,
            'name' => $this->name,
            'description' => $this->description,
            'icon' => $this->icon,
            'tone' => $this->tone,
            'is_active' => $this->is_active,
            'is_system' => $this->is_system,
            'is_app_login' => (bool) $this->is_app_login,
            'permissions' => Role::permissionsFor($this->code),
            'user_count' => $this->users_count ?? null,
        ];
    }
}
