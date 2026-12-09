<?php

declare(strict_types=1);

namespace App\Filament\Widgets;

use App\Enums\FuelType;
use App\Interfaces\FuelPriceProviderInterface;
use App\Services\FuelPrices\Exceptions\FuelWatchException;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Number;

/**
 * Shows today's fuel prices. Prices change at most a few times a day, so they are cached for an
 * hour, and an unreachable price service never breaks the dashboard.
 */
class FuelPricesWidget extends StatsOverviewWidget
{
    private const string CACHE_KEY = 'fuel-prices-widget';

    protected ?string $pollingInterval = null;

    protected FuelPriceProviderInterface $fuelPriceProvider;

    public function boot(FuelPriceProviderInterface $fuelPriceProvider): void
    {
        $this->fuelPriceProvider = $fuelPriceProvider;
    }

    protected function getHeading(): string
    {
        return __('Fuel prices');
    }

    /**
     * @return array<Stat>
     */
    protected function getStats(): array
    {
        try {
            $prices = $this->cachedPrices();
        } catch (FuelWatchException $exception) {
            report($exception);

            return [
                Stat::make(__('Fuel prices'), __('Fuel prices unavailable')),
            ];
        }

        return \array_map(
            fn (array $price): Stat => Stat::make($price['label'], $price['value']),
            $prices,
        );
    }

    /**
     * @return list<array{label: string, value: string}>
     *
     * @throws FuelWatchException
     */
    private function cachedPrices(): array
    {
        return Cache::remember(
            self::CACHE_KEY,
            now()->addHour(),
            fn (): array => \array_map(
                function (FuelType $fuelType): array {
                    $price = $this->fuelPriceProvider->currentPrice($fuelType);

                    return [
                        'label' => $fuelType->getLabel(),
                        'value' => \sprintf(
                            '%s / %s',
                            Number::currency(($price->pricePerUnitCents / 100), 'EUR', 'nl'),
                            $price->unit === 'litre' ? __('litre') : $price->unit,
                        ),
                    ];
                },
                FuelType::cases(),
            ),
        );
    }
}
