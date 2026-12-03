<?php

namespace App\Http\Requests\Settings;

use App\Enums\NegativeStockPolicy;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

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
            'negative_stock_policy' => ['sometimes', Rule::enum(NegativeStockPolicy::class)],
            'return_window_days' => ['sometimes', 'integer', 'between:0,365'],
            'is_pin_required_discount' => ['sometimes', 'boolean'],
            'is_pin_required_below_min_price' => ['sometimes', 'boolean'],
            'is_pin_required_over_stock' => ['sometimes', 'boolean'],
            'is_pin_required_void' => ['sometimes', 'boolean'],
            'is_pin_required_refund' => ['sometimes', 'boolean'],
            'is_pin_required_late_return' => ['sometimes', 'boolean'],
        ];
    }
}
