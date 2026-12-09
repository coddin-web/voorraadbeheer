<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Interfaces\FuelPriceProviderInterface;
use App\Providers\AppServiceProvider;
use App\Services\FuelPrices\FuelWatchClient;
use App\Services\FuelPrices\StaticFuelPriceProvider;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\TestCase;

#[CoversClass(AppServiceProvider::class)]
#[CoversClass(StaticFuelPriceProvider::class)]
final class FuelPriceProviderBindingTest extends TestCase
{
    public function test_the_static_driver_resolves_the_static_provider(): void
    {
        \config(['services.fuelwatch.driver' => 'static']);

        self::assertInstanceOf(StaticFuelPriceProvider::class, $this->app->make(FuelPriceProviderInterface::class));
    }

    public function test_the_http_driver_resolves_the_fuelwatch_client(): void
    {
        \config(['services.fuelwatch.driver' => 'http']);

        self::assertInstanceOf(FuelWatchClient::class, $this->app->make(FuelPriceProviderInterface::class));
    }
}
