<?php

namespace App\Http\Requests\Lookup;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The new display order of a lookup list: every code of the list, first to last.
 */
class ReorderLookupRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('manage-settings');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'codes' => ['required', 'array', 'list'],
            'codes.*' => ['string', 'distinct'],
        ];
    }

    /**
     * @return list<string>
     */
    public function codes(): array
    {
        return array_values($this->validated('codes'));
    }
}
