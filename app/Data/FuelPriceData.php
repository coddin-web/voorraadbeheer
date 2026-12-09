<?php

declare(strict_types=1);

namespace App\Data;

use App\Enums\FuelType;
use App\Services\FuelPrices\Exceptions\FuelWatchException;
use Carbon\CarbonImmutable;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

#[MapOutputName(SnakeCaseMapper::class)]
final class FuelPriceData extends Data
{
    public function __construct(
        public readonly FuelType $fuelType,
        public readonly int $pricePerUnitCents,
        public readonly string $unit,
        public readonly CarbonImmutable $measuredAt,
    ) {
    }

    /**
     * The response is validated here, so the rest of the application can trust the typed data.
     *
     * @param array<mixed> $response
     *
     * @throws FuelWatchException
     */
    public static function fromResponse(array $response): self
    {
        $fuelType = \is_string(self::value($response, 'fuel_type')) ? FuelType::tryFrom(self::value($response, 'fuel_type')) : null;
        $pricePerUnitCents = self::value($response, 'price_per_unit_cents');
        $unit = self::value($response, 'unit');
        $measuredAt = self::value($response, 'measured_at');

        if ($fuelType === null || !\is_int($pricePerUnitCents) || !\in_array($unit, ['litre', 'kWh'], true) || !\is_string($measuredAt)) {
            throw FuelWatchException::malformedResponse();
        }

        try {
            $measuredAtDate = CarbonImmutable::parse($measuredAt);
        } catch (\Throwable $exception) {
            throw FuelWatchException::malformedResponse($exception);
        }

        return new self(
            fuelType: $fuelType,
            pricePerUnitCents: $pricePerUnitCents,
            unit: $unit,
            measuredAt: $measuredAtDate,
        );
    }

    /**
     * @param array<mixed> $response
     */
    private static function value(array $response, string $key): mixed
    {
        return \array_key_exists($key, $response) ? $response[$key] : null;
    }
}
