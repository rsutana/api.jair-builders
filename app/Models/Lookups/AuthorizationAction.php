<?php

namespace App\Models\Lookups;

/**
 * Clerk actions that may need the Owner PIN. `is_pin_required` switches each rule on or off.
 *
 * @property bool $is_pin_required
 */
class AuthorizationAction extends Lookup
{
    public const DISCOUNT_OVER_LIMIT = 'discount_over_limit';

    public const BELOW_MIN_PRICE = 'below_min_price';

    public const OVER_STOCK = 'over_stock';

    public const VOID = 'void';

    public const REFUND = 'refund';

    public const LATE_RETURN = 'late_return';

    public const EXTRA_FIELDS = [
        'is_pin_required' => ['boolean'],
    ];

    protected $table = 'authorization_actions';

    /**
     * @return array<string, string>
     */
    protected function extraCasts(): array
    {
        return [
            'is_pin_required' => 'boolean',
        ];
    }

    public static function requiresPin(string $code): bool
    {
        return (bool) (static::cached()->get($code)->is_pin_required ?? true);
    }
}
