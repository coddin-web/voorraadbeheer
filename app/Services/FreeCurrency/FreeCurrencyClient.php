<?php

declare(strict_types=1);

namespace App\Services\FreeCurrency;

use App\Data\ExchangeRateData;
use App\Interfaces\ExchangeRateProviderInterface;
use App\Services\FreeCurrency\Exceptions\FreeCurrencyException;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;

/**
 * Reads historical daily rates from freecurrencyapi.com. The free plan allows ten requests a
 * minute, so a rate is kept for the rest of the run: an import asks for the same currency and
 * day once, however many purchases share them.
 */
final class FreeCurrencyClient implements ExchangeRateProviderInterface
{
    private const string BASE_CURRENCY = 'EUR';

    /**
     * @var array<string, ExchangeRateData>
     */
    private array $rates = [];

    public function unitsPerEuro(string $currency, CarbonImmutable $date): ExchangeRateData
    {
        $day = $date->format('Y-m-d');
        $cacheKey = $currency . '@' . $day;

        if (\array_key_exists($cacheKey, $this->rates)) {
            return $this->rates[$cacheKey];
        }

        if (\preg_match('/^[A-Z]{3}$/', $currency) !== 1) {
            throw FreeCurrencyException::unsupportedCurrency($currency);
        }

        if (!$date->startOfDay()->isBefore(CarbonImmutable::today())) {
            throw FreeCurrencyException::rateNotYetAvailable($currency, $day);
        }

        $apiKey = Config::string('services.freecurrency.api_key');

        if ($apiKey === '') {
            throw FreeCurrencyException::missingApiKey();
        }

        try {
            $response = Http::baseUrl(Config::string('services.freecurrency.base_url'))
                ->timeout(Config::integer('services.freecurrency.timeout'))
                ->acceptJson()
                ->withHeaders(['apikey' => $apiKey])
                ->get(
                    'historical',
                    [
                        'date' => $day,
                        'base_currency' => self::BASE_CURRENCY,
                        'currencies' => $currency,
                    ],
                );
        } catch (ConnectionException $exception) {
            throw FreeCurrencyException::couldNotConnect($exception);
        }

        if ($response->status() !== 200) {
            throw FreeCurrencyException::fromStatus($response->status());
        }

        $body = $response->json();

        if (!\is_array($body)) {
            throw FreeCurrencyException::malformedResponse();
        }

        return $this->rates[$cacheKey] = ExchangeRateData::fromResponse($body, $currency, $date->startOfDay());
    }
}
