<?php

namespace App\Policies;

use App\Models\StockTransfer;
use App\Models\User;

/**
 * Both stores see a transfer; the one that gets it receives it, the one that sent it may cancel it.
 */
class StockTransferPolicy
{
    public function view(User $user, StockTransfer $transfer): bool
    {
        return $user->can('transfer-stock') && ($user->canAccessStore($transfer->from_store_id) || $user->canAccessStore($transfer->to_store_id));
    }

    public function receive(User $user, StockTransfer $transfer): bool
    {
        return $user->can('transfer-stock') && $user->canAccessStore($transfer->to_store_id);
    }

    public function cancel(User $user, StockTransfer $transfer): bool
    {
        return $user->can('transfer-stock') && $user->canAccessStore($transfer->from_store_id);
    }
}
