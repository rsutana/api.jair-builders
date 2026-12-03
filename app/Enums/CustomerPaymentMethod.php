<?php

namespace App\Enums;

enum CustomerPaymentMethod: string
{
    case Cash = 'cash';
    case Ewallet = 'ewallet';
    case Check = 'check';
    case Bank = 'bank';

    public function label(): string
    {
        return match ($this) {
            self::Cash => 'Cash',
            self::Ewallet => 'GCash / Maya',
            self::Check => 'Check',
            self::Bank => 'Bank transfer',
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
