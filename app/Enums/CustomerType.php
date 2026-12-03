<?php

namespace App\Enums;

enum CustomerType: string
{
    case System = 'system';
    case Business = 'business';
    case Individual = 'individual';

    public function label(): string
    {
        return match ($this) {
            self::System => 'System',
            self::Business => 'Business',
            self::Individual => 'Individual',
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
