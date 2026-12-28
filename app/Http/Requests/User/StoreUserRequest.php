<?php

namespace App\Http\Requests\User;

use App\Models\Lookups\Role;
use App\Models\User;
use App\Rules\NotEasyToGuess;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreUserRequest extends FormRequest
{
    use StoreAssignment;

    public function authorize(): bool
    {
        return $this->user()->can('manage-users');
    }

    protected function prepareForValidation(): void
    {
        $this->assignOnlyStore();

        if (is_string($this->input('mobile'))) {
            $this->merge(['mobile' => User::normalizeMobile($this->input('mobile'))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $isAppLogin = $this->isAppLogin();

        return [
            'name' => ['required', 'string', 'max:120'],
            'username' => ['nullable', Rule::requiredIf(! $isAppLogin), 'string', 'max:40', 'alpha_dash', 'unique:users,username'],
            'email' => ['nullable', 'email', 'max:255', 'unique:users,email'],
            'role' => ['required', 'string', Role::rule()],
            'pin' => ['nullable', 'required_if:role,owner', 'digits:4', new NotEasyToGuess],
            'mobile' => ['nullable', Rule::requiredIf($isAppLogin && $this->filled('login_pin')), 'regex:'.User::MOBILE_PATTERN, 'unique:users,mobile'],
            'login_pin' => ['nullable', 'string', 'digits:6', new NotEasyToGuess],
            'emergency_contact_name' => ['nullable', 'string', 'max:120'],
            'emergency_contact_mobile' => ['nullable', 'string', 'max:40'],
            'notes' => ['nullable', 'string', 'max:2000'],
            ...$this->storeRules('present', is_string($this->input('role')) ? $this->input('role') : null),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...$this->storeMessages(),
            'mobile.required' => 'Enter the mobile number they sign in with.',
            'mobile.regex' => 'Enter a mobile number like 0917 800 1122.',
            'mobile.unique' => 'Another user has this mobile number.',
        ];
    }

    /**
     * Employees have no username or email here: they never sign in with a password.
     *
     * @return array{name: string, username: string|null, email: string|null, mobile: string|null, role: string, pin: string|null, login_pin: string|null, emergency_contact_name: string|null, emergency_contact_mobile: string|null, notes: string|null, store_ids: list<int>}
     */
    public function userData(): array
    {
        $isAppLogin = $this->isAppLogin();

        return [
            'name' => (string) $this->validated('name'),
            'username' => $isAppLogin ? null : (string) $this->validated('username'),
            'email' => $isAppLogin ? null : $this->validated('email'),
            'mobile' => $this->validated('mobile'),
            'role' => (string) $this->validated('role'),
            'pin' => $this->validated('pin'),
            'login_pin' => $this->validated('login_pin'),
            'emergency_contact_name' => $this->validated('emergency_contact_name'),
            'emergency_contact_mobile' => $this->validated('emergency_contact_mobile'),
            'notes' => $this->validated('notes'),
            'store_ids' => array_map(intval(...), array_values((array) $this->validated('store_ids'))),
        ];
    }

    private function isAppLogin(): bool
    {
        $role = $this->input('role');

        return is_string($role) && Role::usesAppLogin($role);
    }
}
