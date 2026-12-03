<?php

namespace App\Http\Requests\Settings;

use App\Models\Lookups\NegativeStockPolicy;
use Illuminate\Foundation\Http\FormRequest;

class UpdateSettingsRequest extends FormRequest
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
            'business_name' => ['sometimes', 'string', 'max:160'],
            'business_tagline' => ['sometimes', 'nullable', 'string', 'max:160'],
            'tin' => ['sometimes', 'nullable', 'string', 'max:40'],
            'address' => ['sometimes', 'nullable', 'string', 'max:255'],
            'receipt_footer' => ['sometimes', 'nullable', 'string', 'max:255'],
            'is_vat_registered' => ['sometimes', 'boolean'],
            'is_vat_inclusive' => ['sometimes', 'boolean'],
            'vat_rate' => ['sometimes', 'numeric', 'between:0,50'],
            'clerk_discount_limit' => ['sometimes', 'numeric', 'between:0,100'],
            'negative_stock_policy' => ['sometimes', NegativeStockPolicy::rule()],
            'return_window_days' => ['sometimes', 'integer', 'between:0,365'],
        ];
    }
}
