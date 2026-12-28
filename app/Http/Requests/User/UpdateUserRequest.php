<?php

namespace App\Http\Requests\User;

use App\Models\Lookups\Role;
use App\Models\User;
use App\Rules\NotEasyToGuess;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateUserRequest extends FormRequest
{
    use StoreAssignment;

    public function authorize(): bool
    {
        return $this->user()->can('manage-users');
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('mobile'))) {
            $this->merge(['mobile' => User::normalizeMobile($this->input('mobile'))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var User $target */
        $target = $this->route('user');

        return [
            'name' => ['sometimes', 'string', 'max:120'],
            'email' => ['sometimes', 'nullable', 'email', 'max:255', Rule::unique('users', 'email')->ignore($target->id)],
            'role' => ['sometimes', 'string', Role::rule()],
            'is_active' => ['sometimes', 'boolean'],
            'mobile' => ['sometimes', 'nullable', 'regex:'.User::MOBILE_PATTERN, Rule::unique('users', 'mobile')->ignore($target->id)],
            'login_pin' => ['sometimes', 'nullable', 'string', 'digits:6', new NotEasyToGuess],
            'emergency_contact_name' => ['sometimes', 'nullable', 'string', 'max:120'],
            'emergency_contact_mobile' => ['sometimes', 'nullable', 'string', 'max:40'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
            ...$this->storeRules($this->losesEveryStore($target) ? 'required' : 'sometimes', $this->roleAfter($target)),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...$this->storeMessages(),
            'mobile.regex' => 'Enter a mobile number like 0917 800 1122.',
            'mobile.unique' => 'Another user has this mobile number.',
        ];
    }

    /**
     * Whoever ends up with a sign-in PIN needs the mobile number that goes with it.
     *
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            /** @var User $target */
            $target = $this->route('user');
            $hasLogin = $this->has('login_pin') ? $this->filled('login_pin') : $target->login_pin !== null;
            $hasMobile = $this->has('mobile') ? $this->filled('mobile') : $target->mobile !== null;

            if ($target->signsInWithPin() && $hasLogin && ! $hasMobile) {
                $validator->errors()->add('mobile', 'Enter the mobile number they sign in with.');
            }
        }];
    }

    private function roleAfter(User $target): string
    {
        return is_string($this->input('role')) ? $this->input('role') : $target->role;
    }

    /**
     * Someone who saw every store gets a role that doesn't, and has no store of their own yet.
     */
    private function losesEveryStore(User $target): bool
    {
        return ! in_array('view-all-stores', Role::permissionsFor($this->roleAfter($target)), true) && $target->stores()->doesntExist();
    }
}
