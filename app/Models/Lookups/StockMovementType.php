<?php

namespace App\Models\Lookups;

/**
 * Kinds of stock ledger entries.
 */
class StockMovementType extends Lookup
{
    public const SALE = 'sale';

    public const SALE_VOID = 'sale_void';

    public const RETURN_GOOD = 'return_good';

    public const RETURN_DAMAGED = 'return_damaged';

    public const RECEIPT = 'receipt';

    public const RECEIPT_DAMAGED = 'receipt_damaged';

    public const ADJUSTMENT = 'adjustment';

    public const DAMAGED_RESTORE = 'damaged_restore';

    public const WRITE_OFF = 'write_off';

    public const TRANSFER_OUT = 'transfer_out';

    public const TRANSFER_IN = 'transfer_in';

    public const TRANSFER_IN_DAMAGED = 'transfer_in_damaged';

    public const TRANSFER_CANCELLED = 'transfer_cancelled';

    protected $table = 'stock_movement_types';
}
