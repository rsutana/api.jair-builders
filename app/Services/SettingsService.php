<?php

namespace App\Services;

use App\Enums\AuthorizationAction;
use App\Enums\NegativeStockPolicy;
use App\Models\StoreSetting;

class SettingsService
{
    private ?StoreSetting $settings = null;

    /**
     * @return array<string, mixed>
     */
    public static function defaults(): array
    {
        return [
            'business_name' => 'Jair Builders, OPC',
            'business_tagline' => 'General Building | General Engineering',
            'receipt_footer' => 'Returns within 7 days with this receipt.',
            'is_vat_registered' => true,
            'is_vat_inclusive' => false,
            'vat_rate' => 12,
            'clerk_discount_limit' => 5,
            'negative_stock_policy' => NegativeStockPolicy::Override,
            'return_window_days' => 7,
        ];
    }

    public function current(): StoreSetting
    {
        return $this->settings ??= StoreSetting::query()->first()
            ?? StoreSetting::query()->create(self::defaults());
    }

    public function forget(): void
    {
        $this->settings = null;
    }

    public function vatRate(): float
    {
        $settings = $this->current();

        return $settings->is_vat_registered ? (float) $settings->vat_rate : 0.0;
    }

    public function isPinRequired(AuthorizationAction $action): bool
    {
        $settings = $this->current();

        return (bool) match ($action) {
            AuthorizationAction::DiscountOverLimit => $settings->is_pin_required_discount,
            AuthorizationAction::BelowMinPrice => $settings->is_pin_required_below_min_price,
            AuthorizationAction::OverStock => $settings->is_pin_required_over_stock,
            AuthorizationAction::Void => $settings->is_pin_required_void,
            AuthorizationAction::Refund => $settings->is_pin_required_refund,
            AuthorizationAction::LateReturn => $settings->is_pin_required_late_return,
        };
    }
}
