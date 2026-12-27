<?php

namespace App\Http\Requests\Auth;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * Employees sign in on their phone with a mobile number and a 6-digit PIN.
 */
class PinLoginRequest extends FormRequest
{
    use LocksAfterFailedAttempts;

    public function authorize(): bool
    {
        return true;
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
        return [
            'mobile' => ['required', 'string', 'max:20'],
            'pin' => ['required', 'string', 'digits:6'],
            'remember' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'mobile.required' => 'Enter your mobile number.',
            'pin.required' => 'Enter your PIN.',
            'pin.digits' => 'The PIN has 6 digits.',
        ];
    }

    public function authenticatedUser(): User
    {
        $this->ensureIsNotLocked();

        $user = User::query()->where('mobile', $this->string('mobile')->toString())->whereNotNull('login_pin')->first();

        if ($user === null || ! $user->signsInWithPin() || ! Hash::check($this->string('pin')->toString(), (string) $user->login_pin)) {
            $this->recordFailedAttempt();

            throw ValidationException::withMessages([
                'mobile' => 'Mobile number or PIN is incorrect. After 5 failed attempts the account locks for 15 minutes.',
            ]);
        }

        if (! $user->is_active) {
            throw ValidationException::withMessages([
                'mobile' => 'This account is deactivated. Ask the Owner to reactivate it.',
            ]);
        }

        $this->clearFailedAttempts();

        return $user;
    }

    protected function throttleKey(): string
    {
        return 'login-pin:'.$this->string('mobile')->toString();
    }
}
