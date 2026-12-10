<?php

declare(strict_types=1);

namespace App\Data;

use App\Enums\AuctionPlatform;
use App\Services\Autorola\Exceptions\AutorolaException;
use Carbon\CarbonImmutable;
use Illuminate\Support\Arr;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * A vehicle bought on an auction platform, in the shape the application stores it. Each platform
 * gets its own named constructor, so the rest of the import does not depend on the platform.
 */
#[MapOutputName(SnakeCaseMapper::class)]
final class PurchasedLotData extends Data
{
    private const string AUTOROLA_DATE_FORMAT = 'F j Y - H:i T';

    private const string AUTOROLA_AMOUNT_PATTERN = '/^([A-Z]{3})\s+(\d{1,3}(?:,\d{3})*|\d+)(?:\.(\d{1,2}))?$/';

    private const string AUTOROLA_BASIC_SECTION = 'vehicleDescription.sections.basic.';

    private const string AUTOROLA_MILEAGE = 'vehicleDescription.sections.condition.mileage.';

    private const string AUTOROLA_FIRST_REGISTRATION_YEAR = 'vehicleDescription.sections.registrationData.firstRegistration.date.year.value';

    /**
     * The trade date is the local calendar day of the trade, which decides the exchange rate.
     * The moment the auction closed is kept separately, in UTC.
     */
    public function __construct(
        public readonly AuctionPlatform $platform,
        public readonly string $externalId,
        public readonly string $title,
        public readonly ?string $subtitle,
        public readonly ?string $make,
        public readonly ?string $model,
        public readonly ?int $buildYear,
        public readonly ?int $mileageKm,
        public readonly ?int $originalPriceCents,
        public readonly ?string $originalCurrency,
        public readonly CarbonImmutable $tradeDate,
        public readonly CarbonImmutable $closesAt,
    ) {
    }

    /**
     * Combines a row of the purchases list, its trade details and its vehicle presentation. The
     * title is the heading of the purchase, such as "VW Golf", and the subtitle the line below it,
     * with the engine, fuel and gearbox.
     * Without an id, title or readable trade date the purchase cannot be stored, so that is an
     * error; a missing vehicle detail only leaves that field empty. Not every presentation has a
     * model year, so the build year falls back to the year of first registration.
     *
     * @param array<mixed> $trade
     * @param array<mixed> $details
     * @param array<mixed> $presentation
     *
     * @throws AutorolaException
     */
    public static function fromAutorolaResponse(array $trade, array $details, array $presentation): self
    {
        $enrollId = Arr::get($trade, 'enrollId');
        $heading = Arr::get($trade, 'carHeading');
        $subHeading = Arr::get($trade, 'carSubHeading');
        $tradedAt = Arr::get($trade, 'date.long');

        if (!\is_int($enrollId) || !\is_string($heading) || \trim($heading) === '' || !\is_string($tradedAt)) {
            throw AutorolaException::malformedResponse();
        }

        try {
            $localTradedAt = CarbonImmutable::createFromFormat(self::AUTOROLA_DATE_FORMAT, $tradedAt);
        } catch (\Throwable $exception) {
            throw AutorolaException::malformedResponse($exception);
        }

        if (!$localTradedAt instanceof CarbonImmutable) {
            throw AutorolaException::malformedResponse();
        }

        [
            $originalPriceCents,
            $originalCurrency,
        ] = self::autorolaAmount(Arr::get($details, 'amount'));

        return new self(
            platform: AuctionPlatform::Autorola,
            externalId: (string) $enrollId,
            title: \trim($heading),
            subtitle: self::stringOrNull($subHeading),
            make: self::stringOrNull(Arr::get($presentation, self::AUTOROLA_BASIC_SECTION . 'make.value')),
            model: self::stringOrNull(Arr::get($presentation, self::AUTOROLA_BASIC_SECTION . 'model.value')),
            buildYear: self::intOrNull(Arr::get($presentation, self::AUTOROLA_BASIC_SECTION . 'modelYear.value'))
                ?? self::intOrNull(Arr::get($presentation, self::AUTOROLA_FIRST_REGISTRATION_YEAR)),
            mileageKm: Arr::get($presentation, self::AUTOROLA_MILEAGE . 'unit.value') === 'KM'
                ? self::intOrNull(Arr::get($presentation, self::AUTOROLA_MILEAGE . 'amount.value'))
                : null,
            originalPriceCents: $originalPriceCents,
            originalCurrency: $originalCurrency,
            tradeDate: CarbonImmutable::parse($localTradedAt->format('Y-m-d')),
            closesAt: $localTradedAt->utc(),
        );
    }

    /**
     * Autorola formats amounts for the en_GB locale: a currency code, a comma between thousands
     * and at most two decimals, such as "DKK 189,500" or "EUR 25,446.50".
     *
     * @return array{0: int|null, 1: string|null}
     *
     * @throws AutorolaException
     */
    private static function autorolaAmount(mixed $amount): array
    {
        if ($amount === null || $amount === '') {
            return [
                null,
                null,
            ];
        }

        if (!\is_string($amount) || \preg_match(self::AUTOROLA_AMOUNT_PATTERN, \trim($amount), $matches) !== 1) {
            throw AutorolaException::malformedResponse();
        }

        $whole = \str_replace(',', '', $matches[2]);
        $fraction = \str_pad(($matches[3] ?? ''), 2, '0');

        return [
            (int) ($whole . $fraction),
            $matches[1],
        ];
    }

    private static function stringOrNull(mixed $value): ?string
    {
        return \is_string($value) && \trim($value) !== '' ? \trim($value) : null;
    }

    private static function intOrNull(mixed $value): ?int
    {
        if (\is_string($value) && \ctype_digit($value)) {
            return (int) $value;
        }

        return \is_int($value) ? $value : null;
    }
}
