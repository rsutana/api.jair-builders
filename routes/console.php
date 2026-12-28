<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('pos:release-held-sales')->dailyAt('23:55');
Schedule::command('exports:prune')->dailyAt('02:30');
