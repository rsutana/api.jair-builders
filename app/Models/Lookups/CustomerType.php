<?php

namespace App\Models\Lookups;

/**
 * Kinds of customer. The system type is reserved for the walk-in customer.
 */
class CustomerType extends Lookup
{
    public const SYSTEM = 'system';

    public const BUSINESS = 'business';

    public const INDIVIDUAL = 'individual';

    public const ALLOWS_CREATE = true;

    protected $table = 'customer_types';

    /**
     * Types a person may pick for a customer (all but the walk-in system type).
     *
     * @return list<string>
     */
    public static function selectableCodes(): array
    {
        return array_values(static::options()->keys()->reject(fn (string $code): bool => $code === self::SYSTEM)->all());
    }
}
