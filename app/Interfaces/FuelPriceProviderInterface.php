<?php

declare(strict_types=1);

namespace App\Interfaces;

use App\Data\FuelPriceData;
use App\Enums\FuelType;
use App\Services\FuelPrices\Exceptions\FuelWatchException;

interface FuelPriceProviderInterface
{
    /**
     * @throws FuelWatchException
     */
    public function currentPrice(FuelType $fuelType): FuelPriceData;
}
