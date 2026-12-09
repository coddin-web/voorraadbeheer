<?php

declare(strict_types=1);

namespace App\Exceptions;

use App\Models\Vehicle;

final class VehicleAlreadySoldException extends \DomainException
{
    public static function forVehicle(Vehicle $vehicle): self
    {
        return new self(\sprintf('Vehicle %s has already been sold.', $vehicle->stock_number));
    }
}
