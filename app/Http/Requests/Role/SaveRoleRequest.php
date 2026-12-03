<?php

namespace App\Http\Requests\Role;

use App\Models\Lookups\Permission;
use Illuminate\Foundation\Http\FormRequest;

class SaveRoleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('manage-users');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $creating = $this->isMethod('post');

        return [
            'code' => $creating ? ['nullable', 'string', 'max:40', 'regex:/^[a-z0-9_]+$/'] : ['prohibited'],
            'name' => [$creating ? 'required' : 'sometimes', 'string', 'max:120'],
            'description' => ['sometimes', 'nullable', 'string', 'max:255'],
            'is_active' => ['sometimes', 'boolean'],
            'permissions' => [$creating ? 'required' : 'sometimes', 'array'],
            'permissions.*' => ['string', 'distinct', Permission::rule()],
        ];
    }
}
