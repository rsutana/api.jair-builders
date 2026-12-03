<?php

namespace App\Enums;

enum AdjustmentMode: string
{
    case Count = 'count';
    case Delta = 'delta';

    public function label(): string
    {
        return match ($this) {
            self::Count => 'Counted quantity',
            self::Delta => 'Adjust by ±',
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
