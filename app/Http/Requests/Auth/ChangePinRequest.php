<?php

namespace App\Http\Requests\Auth;

use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Hash;

class ChangePinRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->signsInWithPin() && $this->user()->login_pin !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'current_pin' => ['required', 'string', function (string $attribute, mixed $value, Closure $fail): void {
                if (! Hash::check((string) $value, (string) $this->user()->login_pin)) {
                    $fail('This is not your current PIN.');
                }
            }],
            'pin' => ['bail', 'required', 'string', 'digits:6', 'confirmed', 'different:current_pin', function (string $attribute, mixed $value, Closure $fail): void {
                if ($this->isEasyToGuess((string) $value)) {
                    $fail('This PIN is too easy to guess. Mix the digits.');
                }
            }],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'pin.digits' => 'The PIN has 6 digits.',
            'pin.confirmed' => 'The two PINs are not the same.',
            'pin.different' => 'Choose a PIN other than the current one.',
        ];
    }

    /**
     * One digit repeated, or digits counting up or down.
     */
    private function isEasyToGuess(string $pin): bool
    {
        return count(array_unique(str_split($pin))) === 1
            || str_contains('01234567890', $pin)
            || str_contains('09876543210', $pin);
    }
}
