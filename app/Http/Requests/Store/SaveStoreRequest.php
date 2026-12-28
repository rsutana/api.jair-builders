<?php

namespace App\Http\Requests\Store;

use App\Models\Store;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Adding a store (POST) or changing one (PATCH, only what is sent).
 */
class SaveStoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('manage-settings');
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('code'))) {
            $this->merge(['code' => strtoupper(trim($this->input('code')))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $store = $this->route('store');
        $id = $store instanceof Store ? $store->id : null;
        $presence = $id === null ? 'required' : 'sometimes';

        return [
            'code' => [$presence, 'string', 'regex:/^[A-Z0-9]{2,6}$/', Rule::unique('stores', 'code')->ignore($id)],
            'name' => [$presence, 'string', 'max:80', Rule::unique('stores', 'name')->ignore($id)],
            'address' => ['sometimes', 'nullable', 'string', 'max:255'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:40'],
            'tin' => ['sometimes', 'nullable', 'string', 'max:40'],
            'receipt_footer' => ['sometimes', 'nullable', 'string', 'max:255'],
            'is_active' => [$id === null ? 'prohibited' : 'sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'code.regex' => '2 to 6 letters or numbers, like ANT.',
            'code.unique' => 'Another store has this code.',
            'name.unique' => 'Another store has this name.',
        ];
    }
}
