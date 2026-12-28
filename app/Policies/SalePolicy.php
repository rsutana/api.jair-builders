<?php

namespace App\Policies;

use App\Models\Sale;
use App\Models\User;

class SalePolicy
{
    /**
     * Only sales of stores the user works in: all of them for owners, their own for clerks.
     */
    public function view(User $user, Sale $sale): bool
    {
        return $user->canAccessStore($sale->store_id) && ($user->can('view-all-sales') || $sale->cashier_id === $user->id);
    }
}
