<?php

declare(strict_types=1);

namespace App\Services\Lots;

use App\Data\ExchangeRateData;
use App\Data\PurchasedLotData;
use App\Interfaces\ExchangeRateProviderInterface;
use App\Models\Lot;
use App\Services\FreeCurrency\Exceptions\FreeCurrencyException;
use App\Services\Loggers\LotLogger;

/**
 * Stores a purchased vehicle as a lot, with one canonical make name and its purchase price in
 * euros at the exchange rate of the trade date. A purchase is found again by its platform and id, so importing it twice
 * updates the lot instead of adding a duplicate.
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
     */
    public function handle(PurchasedLotData $purchase): Lot
    {
        $rate = $this->exchangeRate($purchase);

        return Lot::query()->updateOrCreate(
            [
                'platform' => $purchase->platform,
                'external_id' => $purchase->externalId,
            ],
            [
                'title' => $purchase->title,
                'make' => $this->normalizeMake->handle($purchase->make),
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
            ],
        );
    }

    private function exchangeRate(PurchasedLotData $purchase): ?ExchangeRateData
    {
        if ($purchase->originalCurrency === null) {
            return null;
        }

        if ($purchase->originalCurrency === self::EURO) {
            return ExchangeRateData::euro($purchase->tradeDate);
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
