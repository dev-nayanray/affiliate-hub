<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('hub:sync-due')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('hub:health')->hourly();
Schedule::command('hub:fx-fetch')->dailyAt('17:00')->timezone('Europe/Berlin'); // ECB publishes around 16:00 CET
Schedule::command('hub:prune')->daily();
