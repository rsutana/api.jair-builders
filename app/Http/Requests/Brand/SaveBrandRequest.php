<?php

namespace App\Http\Requests\Brand;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Create (POST) or update (PATCH) a product brand.
 */
class SaveBrandRequest extends FormRequest
{
    /**
     * Whoever adds products can add a missing brand from the product form; changing one affects
     * every product of the brand and stays in Users & settings.
     */
    public function authorize(): bool
    {
        return $this->user()->can('manage-settings') || ($this->isMethod('post') && $this->user()->can('manage-products'));
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => [$this->isMethod('post') ? 'required' : 'sometimes', 'required', 'string', 'max:120', Rule::unique('brands', 'name')->ignore($this->route('brand'))],
            'category_ids' => ['sometimes', 'array'],
            'category_ids.*' => ['integer', 'distinct', 'exists:categories,id'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.unique' => 'There is already a brand with this name.',
        ];
    }
}
