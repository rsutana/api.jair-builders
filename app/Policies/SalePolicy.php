<?php

namespace App\Policies;

use App\Models\Sale;
use App\Models\User;

class SalePolicy
{
    /**
     * Owners see every sale; clerks only the ones they rang up.
     */
    public function view(User $user, Sale $sale): bool
    {
        return $user->can('view-all-sales') || $sale->cashier_id === $user->id;
    }
}
