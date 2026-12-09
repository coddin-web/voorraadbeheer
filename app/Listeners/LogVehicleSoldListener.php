<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Events\VehicleSoldEvent;
use App\Services\Loggers\VehicleLogger;

final class LogVehicleSoldListener
{
    public function handle(VehicleSoldEvent $event): void
    {
        VehicleLogger::info(\sprintf(
            'Vehicle %s sold at branch %s.',
            $event->vehicle->stock_number,
            $event->vehicle->branch->name,
        ));
    }
}
