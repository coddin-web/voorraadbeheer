<?php

declare(strict_types=1);

namespace App\Services\FuelPrices;

use App\Data\FuelPriceData;
use App\Enums\FuelType;
use App\Interfaces\FuelPriceProviderInterface;
use Carbon\CarbonImmutable;

/**
 * Returns fixed, made-up prices, so the application works without network access.
 */
final class StaticFuelPriceProvider implements FuelPriceProviderInterface
{
    public function currentPrice(FuelType $fuelType): FuelPriceData
    {
        return new FuelPriceData(
            fuelType: $fuelType,
            pricePerUnitCents: match ($fuelType) {
                FuelType::Petrol, FuelType::Hybrid => 199,
                FuelType::Diesel => 179,
                FuelType::Electric => 39,
            },
            unit: $fuelType === FuelType::Electric ? 'kWh' : 'litre',
            measuredAt: CarbonImmutable::today(),
        );
    }
}
