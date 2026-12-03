<?php

namespace App\Enums;

enum DocumentType: string
{
    case Invoice = 'INV';
    case SaleReturn = 'RET';
    case Void = 'VOID';
    case PurchaseOrder = 'PO';
    case GoodsReceipt = 'GR';
    case Adjustment = 'ADJ';
    case Payment = 'PAY';
    case Authorization = 'AUTH';
    case PriceChange = 'PRC';
    case Audit = 'AUD';
    case HeldSale = 'HLD';

    public function label(): string
    {
        return match ($this) {
            self::Invoice => 'Sales invoice',
            self::SaleReturn => 'Return',
            self::Void => 'Void',
            self::PurchaseOrder => 'Purchase order',
            self::GoodsReceipt => 'Goods receipt',
            self::Adjustment => 'Adjustment',
            self::Payment => 'Payment',
            self::Authorization => 'Owner authorization',
            self::PriceChange => 'Price change',
            self::Audit => 'Settings change',
            self::HeldSale => 'Held sale',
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
