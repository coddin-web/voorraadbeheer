<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Schedule;

// Runs at night so the stock overview shows the stale flags when the branches open.
Schedule::command('vehicles:flag-stale')->dailyAt('03:00')->withoutOverlapping();

// Every morning the whole Autorola history is read again, so corrections made in Autorola reach
// the lots before the working day starts. The imports are spread out over about an hour.
Schedule::command(
    'autorola:import-purchases',
    [
        '--from' => Config::string('services.autorola.history_start'),
        '--to' => now('Europe/Amsterdam')->format('Y-m-d'),
    ],
)->dailyAt('06:00')->timezone('Europe/Amsterdam')->withoutOverlapping();
