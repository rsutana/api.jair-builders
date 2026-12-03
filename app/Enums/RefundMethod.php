<?php

namespace App\Enums;

enum RefundMethod: string
{
    case Cash = 'cash';
    case Original = 'original';
    case Credit = 'credit';

    public function label(): string
    {
        return match ($this) {
            self::Cash => 'Cash',
            self::Original => 'Original method',
            self::Credit => 'Credit to account',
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
