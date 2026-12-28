<?php

namespace App\Http\Requests\Auth;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LoginRequest extends FormRequest
{
    use LocksAfterFailedAttempts;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'login' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'login.required' => 'Enter your username or email.',
            'password.required' => 'Enter your password.',
        ];
    }

    /**
     * Resolve the user for the given username or email, enforcing the lock after failed attempts.
     */
    public function authenticatedUser(): User
    {
        $login = $this->accountName();
        $user = User::query()
            ->where('username', $login)
            ->orWhere('email', $login)
            ->first();

        $this->ensureIsNotLocked($user);

        if (! $this->secretMatches($this->string('password')->toString(), $user?->password) || $user === null) {
            $this->recordFailedAttempt($user);

            throw ValidationException::withMessages([
                'login' => 'Username or password is incorrect. After 5 failed attempts the account locks for 15 minutes.',
            ]);
        }

        if (! $user->is_active) {
            throw ValidationException::withMessages([
                'login' => 'This account is deactivated. Ask the Owner to reactivate it.',
            ]);
        }

        $this->clearFailedAttempts($user);

        return $user;
    }

    protected function accountName(): string
    {
        return Str::lower(trim($this->string('login')->toString()));
    }
}
