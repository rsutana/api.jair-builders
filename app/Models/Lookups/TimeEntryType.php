<?php

namespace App\Models\Lookups;

/**
 * Kinds of time in a shift. Only `is_counted` ones add to the hours worked.
 *
 * @property bool $is_counted
 */
class TimeEntryType extends Lookup
{
    public const WORK = 'work';

    public const BREAK = 'break';

    protected $table = 'time_entry_types';

    /**
     * @return array<string, string>
     */
    protected function extraCasts(): array
    {
        return ['is_counted' => 'boolean'];
    }

    public static function isCounted(string $code): bool
    {
        return static::option($code)->is_counted;
    }
}
