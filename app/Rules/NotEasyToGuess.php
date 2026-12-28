<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Translation\PotentiallyTranslatedString;

/**
 * Refuses a PIN of one digit repeated, or of digits counting up or down.
 */
class NotEasyToGuess implements ValidationRule
{
    /**
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $pin = is_scalar($value) ? (string) $value : '';

        if ($pin !== '' && (count(array_unique(str_split($pin))) === 1 || str_contains('01234567890', $pin) || str_contains('09876543210', $pin))) {
            $fail('This PIN is too easy to guess. Mix the digits.');
        }
    }
}
