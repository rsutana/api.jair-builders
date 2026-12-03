<?php

namespace App\Models\Lookups;

/**
 * How a sale or an account payment is paid. `behavior` decides what the POS asks for: cash (amount received, change), reference (a reference number of at least `min_reference_length` digits) or account (charge to the customer).
 *
 * @property string $behavior
 * @property int $min_reference_length
 * @property string|null $reference_label
 * @property bool $is_pos
 * @property bool $is_account_payment
 */
class PaymentMethod extends Lookup
{
    public const CASH = 'cash';

    public const EWALLET = 'ewallet';

    public const CARD = 'card';

    public const ACCOUNT = 'account';

    public const CHECK = 'check';

    public const BANK = 'bank';

    public const BEHAVIOR_CASH = 'cash';

    public const BEHAVIOR_REFERENCE = 'reference';

    public const BEHAVIOR_ACCOUNT = 'account';

    public const ALLOWS_CREATE = true;

    public const EXTRA_FIELDS = [
        'behavior' => ['in:cash,reference'],
        'min_reference_length' => ['integer', 'between:0,40'],
        'reference_label' => ['nullable', 'string', 'max:60'],
        'is_pos' => ['boolean'],
        'is_account_payment' => ['boolean'],
    ];

    public const SYSTEM_LOCKED_FIELDS = ['behavior'];

    protected $table = 'payment_methods';

    /**
     * @return array<string, string>
     */
    protected function extraCasts(): array
    {
        return [
            'min_reference_length' => 'integer',
            'is_pos' => 'boolean',
            'is_account_payment' => 'boolean',
        ];
    }

    /**
     * @return list<string>
     */
    public static function chargeCodes(): array
    {
        return array_values(static::cached()->filter(fn (self $row): bool => $row->isCharge())->keys()->all());
    }

    public function isCash(): bool
    {
        return $this->behavior === self::BEHAVIOR_CASH;
    }

    public function isCharge(): bool
    {
        return $this->behavior === self::BEHAVIOR_ACCOUNT;
    }

    public function needsReference(): bool
    {
        return $this->behavior === self::BEHAVIOR_REFERENCE;
    }
}
