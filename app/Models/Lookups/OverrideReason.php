<?php

namespace App\Models\Lookups;

/**
 * Why the Owner approves an override at the counter. The approval stores the reason's wording, not its
 * code, so renaming or deleting an entry never changes what was logged.
 */
class OverrideReason extends Lookup
{
    public const ALLOWS_CREATE = true;

    protected $table = 'override_reasons';
}
