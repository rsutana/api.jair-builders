<?php

namespace App\Http\Requests\User;

use App\Rules\NotEasyToGuess;
use Illuminate\Foundation\Http\FormRequest;

class SetPinRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('manage-users');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['pin' => ['required', 'digits:4', new NotEasyToGuess]];
    }
}
