<?php

namespace App\Http\Requests\Auth;

use App\Exceptions\BusinessRuleException;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LoginRequest extends FormRequest
{
    public const MAX_ATTEMPTS = 5;

    public const LOCK_SECONDS = 900;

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
        $key = $this->throttleKey();

        if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            $minutes = (int) ceil(RateLimiter::availableIn($key) / 60);

            throw BusinessRuleException::locked(
                "Too many failed attempts. The account is locked for {$minutes} more ".($minutes === 1 ? 'minute' : 'minutes').'.',
                RateLimiter::availableIn($key),
            );
        }

        $login = Str::lower(trim($this->string('login')->toString()));

        $user = User::query()
            ->where('username', $login)
            ->orWhere('email', $login)
            ->first();

        if ($user === null || ! Hash::check($this->string('password')->toString(), $user->password)) {
            RateLimiter::hit($key, self::LOCK_SECONDS);

            throw ValidationException::withMessages([
                'login' => 'Username or password is incorrect. After 5 failed attempts the account locks for 15 minutes.',
            ]);
        }

        if (! $user->is_active) {
            throw ValidationException::withMessages([
                'login' => 'This account is deactivated. Ask the Owner to reactivate it.',
            ]);
        }

        RateLimiter::clear($key);

        return $user;
    }

    private function throttleKey(): string
    {
        return 'login:'.Str::lower(trim($this->string('login')->toString()));
    }
}
