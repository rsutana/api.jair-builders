<?php

namespace App\Http\Resources;

use App\Models\StoreSetting;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin StoreSetting
 */
class StoreSettingResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'business_name' => $this->business_name,
            'business_tagline' => $this->business_tagline,
            'tin' => $this->tin,
            'address' => $this->address,
            'receipt_footer' => $this->receipt_footer,
            'is_vat_registered' => $this->is_vat_registered,
            'is_vat_inclusive' => $this->is_vat_inclusive,
            'vat_rate' => (float) $this->vat_rate,
            'clerk_discount_limit' => (float) $this->clerk_discount_limit,
            'negative_stock_policy' => $this->negative_stock_policy->value,
            'return_window_days' => $this->return_window_days,
            'is_pin_required_discount' => $this->is_pin_required_discount,
            'is_pin_required_below_min_price' => $this->is_pin_required_below_min_price,
            'is_pin_required_over_stock' => $this->is_pin_required_over_stock,
            'is_pin_required_void' => $this->is_pin_required_void,
            'is_pin_required_refund' => $this->is_pin_required_refund,
            'is_pin_required_late_return' => $this->is_pin_required_late_return,
        ];
    }
}
