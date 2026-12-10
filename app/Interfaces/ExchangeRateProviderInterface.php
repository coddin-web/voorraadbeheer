<?php

declare(strict_types=1);

namespace App\Interfaces;

use App\Data\ExchangeRateData;
use App\Services\FreeCurrency\Exceptions\FreeCurrencyException;
use Carbon\CarbonImmutable;

interface ExchangeRateProviderInterface
{
    /**
     * Returns how many units of the currency one euro bought on the given day.
     *
     * @throws FreeCurrencyException
     */
    public function unitsPerEuro(string $currency, CarbonImmutable $date): ExchangeRateData;
}
