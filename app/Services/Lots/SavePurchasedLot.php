<?php

declare(strict_types=1);

namespace App\Services\Lots;

use App\Data\ExchangeRateData;
use App\Data\PurchasedLotData;
use App\Interfaces\ExchangeRateProviderInterface;
use App\Models\Lot;
use App\Services\FreeCurrency\Exceptions\FreeCurrencyException;
use App\Services\Loggers\LotLogger;
use Carbon\CarbonImmutable;

/**
 * Stores a purchased vehicle as a lot, with one canonical make name and its purchase price in
 * euros at the exchange rate of the trade date. A purchase is found again by its platform and id, so importing it
 * again updates the lot with what the platform shows now instead of adding a duplicate.
 */
final class SavePurchasedLot
{
    private const string EURO = 'EUR';

    public function __construct(
        private readonly ExchangeRateProviderInterface $exchangeRates,
        private readonly NormalizeMake $normalizeMake,
    ) {
    }

    /**
     * Without an exchange rate the lot is still stored, with its original price and without a
     * price in euros, so one missing rate never stops an import. The next import fills it in.
     * Every import sets synced_at, so it shows when the platform last confirmed the lot.
     */
    public function handle(PurchasedLotData $purchase): Lot
    {
        $lot = (Lot::query()
            ->where('platform', $purchase->platform)
            ->where('external_id', $purchase->externalId)
            ->first() ?? new Lot());
        $rate = $this->exchangeRate($purchase, $lot);
        $make = $this->normalizeMake->handle($purchase->make);

        $lot->fill([
            'platform' => $purchase->platform,
            'external_id' => $purchase->externalId,
            'title' => $this->title($make, $purchase),
            'subtitle' => $purchase->subtitle,
            'make' => $make,
            'model' => $purchase->model,
            'build_year' => $purchase->buildYear,
            'mileage_km' => $purchase->mileageKm,
            'purchase_price_cents' => $rate !== null && $purchase->originalPriceCents !== null
                ? $this->toEuroCents($purchase->originalPriceCents, $rate)
                : null,
            'original_purchase_price_cents' => $purchase->originalPriceCents,
            'original_currency' => $purchase->originalCurrency,
            'exchange_rate' => $rate?->unitsPerEuro,
            'exchange_rate_date' => $rate?->date,
            'closes_at' => $purchase->closesAt,
            'synced_at' => CarbonImmutable::now(),
        ]);
        $lot->save();

        return $lot;
    }

    /**
     * The title is the normalized make and the model, such as "Volkswagen Golf", so every platform
     * writes a make the same way. Without both, the heading of the platform is the title.
     */
    private function title(?string $make, PurchasedLotData $purchase): string
    {
        if ($make === null || $purchase->model === null) {
            return $purchase->title;
        }

        return \sprintf('%s %s', $make, $purchase->model);
    }

    /**
     * A historical rate never changes, so a rate the lot already has for the same currency and
     * trade date is reused. A daily import then asks for no rates, and a failing rate service
     * never empties a price in euros that was already known.
     */
    private function exchangeRate(PurchasedLotData $purchase, Lot $lot): ?ExchangeRateData
    {
        if ($purchase->originalCurrency === null) {
            return null;
        }

        if ($purchase->originalCurrency === self::EURO) {
            return ExchangeRateData::euro($purchase->tradeDate);
        }

        if (
            $lot->exchange_rate !== null
            && $lot->original_currency === $purchase->originalCurrency
            && $lot->exchange_rate_date?->isSameDay($purchase->tradeDate) === true
        ) {
            return new ExchangeRateData(
                currency: $purchase->originalCurrency,
                date: $purchase->tradeDate,
                unitsPerEuro: $lot->exchange_rate,
            );
        }

        try {
            return $this->exchangeRates->unitsPerEuro($purchase->originalCurrency, $purchase->tradeDate);
        } catch (FreeCurrencyException $exception) {
            LotLogger::warning(\sprintf(
                'No exchange rate for %s %s %s on %s, so its price in euros stays empty: %s',
                $purchase->platform->value,
                $purchase->externalId,
                $purchase->originalCurrency,
                $purchase->tradeDate->format('Y-m-d'),
                $exception->getMessage(),
            ));

            return null;
        }
    }

    /**
     * Divides with bcmath and rounds half up, so no cent is lost to float rounding.
     */
    private function toEuroCents(int $originalCents, ExchangeRateData $rate): int
    {
        return (int) \bcround(\bcdiv((string) $originalCents, $rate->unitsPerEuro, 10), 0);
    }
}
