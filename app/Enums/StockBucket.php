<?php

namespace App\Enums;

enum StockBucket: string
{
    case Sellable = 'sellable';
    case Damaged = 'damaged';

    public function label(): string
    {
        return match ($this) {
            self::Sellable => 'Sellable',
            self::Damaged => 'Damaged',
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
