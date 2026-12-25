<?php

use Illuminate\Support\Facades\Schedule;

if (($minutes = min(59, config('attendance.sync_interval'))) > 0) {
    Schedule::command('attendance:sync')->cron("*/{$minutes} * * * *")->withoutOverlapping(60);
}
