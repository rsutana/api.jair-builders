<?php

namespace App\Enums;

enum AdjustmentReason: string
{
    case Damaged = 'damaged';
    case Expired = 'expired';
    case TheftOrLoss = 'theft_or_loss';
    case CountCorrection = 'count_correction';
    case FoundStock = 'found_stock';
    case OpeningBalance = 'opening_balance';

    public function label(): string
    {
        return match ($this) {
            self::Damaged => 'Damaged',
            self::Expired => 'Expired',
            self::TheftOrLoss => 'Theft or loss',
            self::CountCorrection => 'Count correction',
            self::FoundStock => 'Found stock',
            self::OpeningBalance => 'Opening balance',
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
