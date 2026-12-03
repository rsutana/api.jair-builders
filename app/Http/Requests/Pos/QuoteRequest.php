<?php

namespace App\Http\Requests\Pos;

use Illuminate\Foundation\Http\FormRequest;

class QuoteRequest extends FormRequest
{
    use CartRules;

    public function authorize(): bool
    {
        return $this->user()->can('use-pos');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return $this->cartRules();
    }
}
