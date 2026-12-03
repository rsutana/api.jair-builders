<?php

namespace App\Enums;

enum NegativeStockPolicy: string
{
    case Override = 'override';
    case Block = 'block';

    public function label(): string
    {
        return match ($this) {
            self::Override => 'Block, Owner can override',
            self::Block => 'Always block',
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
