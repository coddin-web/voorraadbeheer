<?php

declare(strict_types=1);

namespace App\Services\Vehicles;

use App\Enums\VehicleStatus;
use App\Events\VehicleSoldEvent;
use App\Exceptions\VehicleAlreadySoldException;
use App\Models\Vehicle;

/**
 * Selling a vehicle is the one status change other parts of the application react to, so it
 * goes through this class and announces itself with an event instead of a plain update.
 */
final class MarkVehicleAsSold
{
    /**
     * @throws VehicleAlreadySoldException
     */
    public function handle(Vehicle $vehicle): void
    {
        if ($vehicle->status === VehicleStatus::Sold) {
            throw VehicleAlreadySoldException::forVehicle($vehicle);
        }

        $vehicle->update([
            'status' => VehicleStatus::Sold,
            'sold_at' => now(),
        ]);

        VehicleSoldEvent::dispatch($vehicle);
    }
}
