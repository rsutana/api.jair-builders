<?php

namespace App\Models\Lookups;

/**
 * What an employee taps on the time clock.
 */
class TimePunchType extends Lookup
{
    public const TIME_IN = 'time_in';

    public const BREAK_START = 'break_start';

    public const BREAK_END = 'break_end';

    public const TIME_OUT = 'time_out';

    protected $table = 'time_punch_types';
}
