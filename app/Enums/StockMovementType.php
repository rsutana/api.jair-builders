<?php

namespace App\Enums;

enum StockMovementType: string
{
    case Sale = 'sale';
    case SaleVoid = 'sale_void';
    case ReturnGood = 'return_good';
    case ReturnDamaged = 'return_damaged';
    case Receipt = 'receipt';
    case ReceiptDamaged = 'receipt_damaged';
    case Adjustment = 'adjustment';
    case DamagedRestore = 'damaged_restore';
    case WriteOff = 'write_off';

    public function label(): string
    {
        return match ($this) {
            self::Sale => 'Sale',
            self::SaleVoid => 'Void',
            self::ReturnGood => 'Return',
            self::ReturnDamaged => 'Return · to Damaged',
            self::Receipt => 'Receipt',
            self::ReceiptDamaged => 'Receipt · to Damaged',
            self::Adjustment => 'Adjustment',
            self::DamagedRestore => 'Damaged → sellable',
            self::WriteOff => 'Write-off',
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
