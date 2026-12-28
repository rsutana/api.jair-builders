<?php

namespace App\Http\Requests\Auth;

use App\Rules\NotEasyToGuess;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

class ChangePasswordRequest extends FormRequest
{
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
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', 'different:current_password', Password::defaults()->min(8)],
            'pin' => ['nullable', 'digits:4', new NotEasyToGuess],
        ];
    }
}
