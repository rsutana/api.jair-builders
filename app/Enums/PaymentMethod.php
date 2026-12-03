<?php

namespace App\Enums;

enum PaymentMethod: string
{
    case Cash = 'cash';
    case Ewallet = 'ewallet';
    case Card = 'card';
    case Account = 'account';

    public function label(): string
    {
        return match ($this) {
            self::Cash => 'Cash',
            self::Ewallet => 'GCash / Maya',
            self::Card => 'Card',
            self::Account => 'Charged to account',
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
