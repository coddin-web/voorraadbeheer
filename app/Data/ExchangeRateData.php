<?php

declare(strict_types=1);

namespace App\Data;

use App\Services\FreeCurrency\Exceptions\FreeCurrencyException;
use Carbon\CarbonImmutable;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

#[MapOutputName(SnakeCaseMapper::class)]
final class ExchangeRateData extends Data
{
    /**
     * The rate is a decimal string with eight decimals, so converting money never goes through a
     * float.
     */
    public function __construct(
        public readonly string $currency,
        public readonly CarbonImmutable $date,
        public readonly string $unitsPerEuro,
    ) {
    }

    /**
     * A purchase in euros needs no conversion and no request.
     */
    public static function euro(CarbonImmutable $date): self
    {
        return new self(
            currency: 'EUR',
            date: $date,
            unitsPerEuro: '1.00000000',
        );
    }

    /**
     * The response is validated here, so the rest of the application can trust the typed rate.
     *
     * @param array<mixed> $response
     *
     * @throws FreeCurrencyException
     */
    public static function fromResponse(array $response, string $currency, CarbonImmutable $date): self
    {
        $ratesByDate = self::value($response, 'data');
        $rates = \is_array($ratesByDate) ? self::value($ratesByDate, $date->format('Y-m-d')) : null;
        $rate = \is_array($rates) ? self::value($rates, $currency) : null;

        if ((!\is_float($rate) && !\is_int($rate)) || $rate <= 0) {
            throw FreeCurrencyException::malformedResponse();
        }

        return new self(
            currency: $currency,
            date: $date,
            unitsPerEuro: \sprintf('%.8F', $rate),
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
