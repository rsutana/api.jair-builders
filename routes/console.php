<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('pos:release-held-sales')->dailyAt('23:55');
