<?php

namespace App\Http\Requests\Auth;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Hash;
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
            'password' => ['required', 'string'],
            'remember' => ['sometimes', 'boolean'],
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
     * Resolve the user for the given username or email, enforcing the 5-attempt lock.
     */
    public function authenticatedUser(): User
    {
        $this->ensureIsNotLocked();

        $login = Str::lower(trim($this->string('login')->toString()));

        $user = User::query()
            ->where('username', $login)
            ->orWhere('email', $login)
            ->first();

        if ($user === null || ! Hash::check($this->string('password')->toString(), $user->password)) {
            $this->recordFailedAttempt();

            throw ValidationException::withMessages([
                'login' => 'Username or password is incorrect. After 5 failed attempts the account locks for 15 minutes.',
            ]);
        }

        if (! $user->is_active) {
            throw ValidationException::withMessages([
                'login' => 'This account is deactivated. Ask the Owner to reactivate it.',
            ]);
        }

        $this->clearFailedAttempts();

        return $user;
    }

    protected function throttleKey(): string
    {
        return 'login:'.Str::lower(trim($this->string('login')->toString()));
    }
}
