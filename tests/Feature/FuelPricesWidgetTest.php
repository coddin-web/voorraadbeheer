<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Filament\Widgets\FuelPricesWidget;
use App\Interfaces\FuelPriceProviderInterface;
use App\Models\User;
use App\Services\FuelPrices\Exceptions\FuelWatchException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Mockery;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\TestCase;

#[CoversClass(FuelPricesWidget::class)]
final class FuelPricesWidgetTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->salesperson()->create());
    }

    public function test_it_shows_the_price_of_every_fuel_type(): void
    {
        Livewire::test(FuelPricesWidget::class)
            ->assertSee('Benzine')
            ->assertSee('Diesel')
            ->assertSee('Elektrisch')
            ->assertSee('Hybride')
            ->assertSee('1,99 / liter')
            ->assertSee('0,39 / kWh');
    }

    public function test_it_shows_a_notice_when_the_prices_are_unavailable(): void
    {
        $fuelPriceProvider = Mockery::mock(FuelPriceProviderInterface::class);
        $fuelPriceProvider->allows('currentPrice')->andThrow(FuelWatchException::fromStatus(503));
        $this->app->instance(FuelPriceProviderInterface::class, $fuelPriceProvider);

        Livewire::test(FuelPricesWidget::class)
            ->assertSee('Brandstofprijzen niet beschikbaar')
            ->assertDontSee('Benzine');
    }
}
