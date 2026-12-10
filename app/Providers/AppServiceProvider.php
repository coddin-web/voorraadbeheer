<?php

declare(strict_types=1);

namespace App\Providers;

use App\Interfaces\ExchangeRateProviderInterface;
use App\Interfaces\FuelPriceProviderInterface;
use App\Services\Autorola\AutorolaRequestThrottle;
use App\Services\FreeCurrency\FreeCurrencyClient;
use App\Services\FuelPrices\FuelWatchClient;
use App\Services\FuelPrices\StaticFuelPriceProvider;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\ServiceProvider;

final class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // The static provider keeps the app usable without network access; the HTTP client is opt-in.
        $this->app->scoped(
            FuelPriceProviderInterface::class,
            fn (): FuelPriceProviderInterface => match (Config::string('services.fuelwatch.driver')) {
                'http' => $this->app->make(FuelWatchClient::class),
                default => $this->app->make(StaticFuelPriceProvider::class),
            },
        );

        // One throttle per process, so every Autorola request in a run shares the same interval.
        $this->app->singleton(AutorolaRequestThrottle::class);

        // Scoped, so the rates the client keeps in memory are shared by everything in one run.
        $this->app->scoped(ExchangeRateProviderInterface::class, FreeCurrencyClient::class);
    }

    public function boot(): void
    {
        Date::use(CarbonImmutable::class);
    }
}
