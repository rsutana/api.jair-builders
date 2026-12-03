<?php

namespace App\Enums;

enum Unit: string
{
    case Piece = 'piece';
    case Bag = 'bag';
    case Box = 'box';
    case Can = 'can';
    case Kilo = 'kilo';
    case Length = 'length';
    case Meter = 'meter';
    case Roll = 'roll';
    case Sheet = 'sheet';

    public function label(): string
    {
        return match ($this) {
            self::Piece => 'piece',
            self::Bag => 'bag',
            self::Box => 'box',
            self::Can => 'can',
            self::Kilo => 'kilo',
            self::Length => 'length',
            self::Meter => 'meter',
            self::Roll => 'roll',
            self::Sheet => 'sheet',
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
