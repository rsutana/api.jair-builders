<?php

namespace App\Http\Requests\Category;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Create (POST) or update (PATCH) a product category.
 */
class SaveCategoryRequest extends FormRequest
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
            'name' => [$this->isMethod('post') ? 'required' : 'sometimes', 'string', 'max:120', Rule::unique('categories', 'name')->ignore($this->route('category'))],
            'icon' => ['sometimes', 'nullable', 'string', 'max:60', 'regex:/^i-[a-z0-9]+-[a-z0-9-]+$/'],
            'sort_order' => ['sometimes', 'nullable', 'integer', 'between:0,1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.unique' => 'There is already a category with this name.',
        ];
    }
}
