<?php

namespace App\Models\Lookups;

/**
 * Where a stock transfer stands. Transitions are fixed in StockTransferService.
 */
class TransferStatus extends Lookup
{
    public const IN_TRANSIT = 'in_transit';

    public const RECEIVED = 'received';

    public const CANCELLED = 'cancelled';

    protected $table = 'transfer_statuses';
}
