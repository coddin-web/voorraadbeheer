<?php

declare(strict_types=1);

namespace App\Services\FuelPrices;

use App\Data\FuelPriceData;
use App\Enums\FuelType;
use App\Interfaces\FuelPriceProviderInterface;
use App\Services\FuelPrices\Exceptions\FuelWatchException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;

/**
 * Reads current prices from the public FuelWatch API. Prices are kept for the rest of the
 * request, because one page can ask for the same fuel type more than once.
 */
final class FuelWatchClient implements FuelPriceProviderInterface
{
    /**
     * @var array<string, FuelPriceData>
     */
    private array $prices = [];

    public function currentPrice(FuelType $fuelType): FuelPriceData
    {
        if (\array_key_exists($fuelType->value, $this->prices)) {
            return $this->prices[$fuelType->value];
        }

        try {
            $response = Http::baseUrl(Config::string('services.fuelwatch.base_url'))
                ->timeout(Config::integer('services.fuelwatch.timeout'))
                ->acceptJson()
                ->get('prices/' . $fuelType->value);
        } catch (ConnectionException $exception) {
            throw FuelWatchException::couldNotConnect($exception);
        }

        if ($response->status() !== 200) {
            throw FuelWatchException::fromStatus($response->status());
        }

        $body = $response->json();

        if (!\is_array($body)) {
            throw FuelWatchException::malformedResponse();
        }

        return $this->prices[$fuelType->value] = FuelPriceData::fromResponse($body);
    }
}
