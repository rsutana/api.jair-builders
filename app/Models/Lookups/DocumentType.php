<?php

namespace App\Models\Lookups;

/**
 * Numbered documents. `prefix` and `pad_length` shape the number, e.g. INV-MAIN-2026-00381.
 * `is_per_store`: each store numbers its own, with its code in the number.
 *
 * @property string $prefix
 * @property int $pad_length
 * @property bool $is_per_store
 */
class DocumentType extends Lookup
{
    public const INVOICE = 'INV';

    public const SALE_RETURN = 'RET';

    public const VOID = 'VOID';

    public const PURCHASE_ORDER = 'PO';

    public const GOODS_RECEIPT = 'GR';

    public const ADJUSTMENT = 'ADJ';

    public const PAYMENT = 'PAY';

    public const AUTHORIZATION = 'AUTH';

    public const PRICE_CHANGE = 'PRC';

    public const AUDIT = 'AUD';

    public const HELD_SALE = 'HLD';

    public const TRANSFER = 'TRF';

    public const EXTRA_FIELDS = [
        'prefix' => ['string', 'max:8', 'regex:/^[A-Z0-9]+$/'],
        'pad_length' => ['integer', 'between:3,10'],
    ];

    protected $table = 'document_types';

    /**
     * @return array<string, string>
     */
    protected function extraCasts(): array
    {
        return [
            'pad_length' => 'integer',
            'is_per_store' => 'boolean',
        ];
    }
}
