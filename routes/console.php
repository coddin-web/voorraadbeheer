<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Schedule;

// Runs at night so the stock overview shows the stale flags when the branches open.
Schedule::command('vehicles:flag-stale')->dailyAt('03:00')->withoutOverlapping();
