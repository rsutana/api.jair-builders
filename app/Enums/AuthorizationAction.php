<?php

namespace App\Enums;

enum AuthorizationAction: string
{
    case DiscountOverLimit = 'discount_over_limit';
    case BelowMinPrice = 'below_min_price';
    case OverStock = 'over_stock';
    case Void = 'void';
    case Refund = 'refund';
    case LateReturn = 'late_return';

    public function label(): string
    {
        return match ($this) {
            self::DiscountOverLimit => 'Discount above clerk limit',
            self::BelowMinPrice => 'Price below minimum',
            self::OverStock => 'Sold over stock',
            self::Void => 'Void',
            self::Refund => 'Refund',
            self::LateReturn => 'Return after window',
        };
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
