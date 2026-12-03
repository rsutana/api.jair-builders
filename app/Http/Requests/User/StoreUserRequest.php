<?php

namespace App\Http\Requests\User;

use App\Enums\UserRole;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreUserRequest extends FormRequest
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
        return [
            'name' => ['required', 'string', 'max:120'],
            'username' => ['required', 'string', 'max:40', 'alpha_dash', 'unique:users,username'],
            'email' => ['nullable', 'email', 'max:255', 'unique:users,email'],
            'role' => ['required', Rule::enum(UserRole::class)],
            'pin' => ['nullable', 'required_if:role,owner', 'digits:4'],
        ];
    }

    /**
     * @return array{name: string, username: string, email: string|null, role: string, pin: string|null}
     */
    public function userData(): array
    {
        return [
            'name' => (string) $this->validated('name'),
            'username' => (string) $this->validated('username'),
            'email' => $this->validated('email'),
            'role' => (string) $this->validated('role'),
            'pin' => $this->validated('pin'),
        ];
    }
}
