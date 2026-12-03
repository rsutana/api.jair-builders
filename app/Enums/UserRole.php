<?php

namespace App\Enums;

enum UserRole: string
{
    case Owner = 'owner';
    case Clerk = 'clerk';

    public function label(): string
    {
        return match ($this) {
            self::Owner => 'Owner / Admin',
            self::Clerk => 'Sales Clerk',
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
