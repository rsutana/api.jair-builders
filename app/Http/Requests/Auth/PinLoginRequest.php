<?php

namespace App\Http\Requests\Auth;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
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
        $user = User::query()->where('mobile', $this->accountName())->whereNotNull('login_pin')->first();

        if ($user !== null && ! $user->signsInWithPin()) {
            $user = null;
        }

        $this->ensureIsNotLocked($user);

        if (! $this->secretMatches($this->string('pin')->toString(), $user?->login_pin) || $user === null) {
            $this->recordFailedAttempt($user);

            throw ValidationException::withMessages([
                'mobile' => 'Mobile number or PIN is incorrect. After 5 failed attempts the account locks for 15 minutes.',
            ]);
        }

        if (! $user->is_active) {
            throw ValidationException::withMessages([
                'mobile' => 'This account is deactivated. Ask the Owner to reactivate it.',
            ]);
        }

        $this->clearFailedAttempts($user);

        return $user;
    }

    protected function accountName(): string
    {
        return $this->string('mobile')->toString();
    }
}
