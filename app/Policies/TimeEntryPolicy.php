<?php

namespace App\Policies;

use App\Models\TimeEntry;
use App\Models\User;

class TimeEntryPolicy
{
    /**
     * With the punches, so for the back office only. An entry belongs to the store of its shift.
     */
    public function view(User $user, TimeEntry $entry): bool
    {
        return $user->can('manage-time-records') && $user->canAccessStore((int) $entry->shift?->store_id);
    }

    public function correct(User $user, TimeEntry $entry): bool
    {
        return $this->view($user, $entry);
    }
}
