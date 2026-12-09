<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Data\FuelPriceData;
use App\Enums\FuelType;
use App\Services\FuelPrices\Exceptions\FuelWatchException;
use App\Services\FuelPrices\FuelWatchClient;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\TestCase;

#[CoversClass(FuelWatchClient::class)]
#[CoversClass(FuelPriceData::class)]
#[CoversClass(FuelWatchException::class)]
final class FuelWatchClientTest extends TestCase
{
    private const string PETROL_URL = 'https://api.fuelwatch.example/v1/prices/petrol';

    public function test_it_reads_the_current_price_from_the_api(): void
    {
        Http::fake([
            'api.fuelwatch.example/*' => Http::response($this->fixture('petrol.json')),
        ]);

        $price = $this->app->make(FuelWatchClient::class)->currentPrice(FuelType::Petrol);

        self::assertSame(FuelType::Petrol, $price->fuelType);
        self::assertSame(205, $price->pricePerUnitCents);
        self::assertSame('litre', $price->unit);
        self::assertSame('2026-01-01T08:00:00+00:00', $price->measuredAt->toIso8601String());
        Http::assertSent(fn (Request $request): bool => $request->url() === self::PETROL_URL && $request->method() === 'GET');
    }

    public function test_an_error_status_throws_an_exception(): void
    {
        Http::fake([
            'api.fuelwatch.example/*' => Http::response(status: 500),
        ]);

        $this->expectException(FuelWatchException::class);
        $this->expectExceptionMessage('FuelWatch responded with HTTP status 500.');

        $this->app->make(FuelWatchClient::class)->currentPrice(FuelType::Petrol);
    }

    public function test_a_connection_failure_throws_an_exception(): void
    {
        Http::fake([
            'api.fuelwatch.example/*' => Http::failedConnection(),
        ]);

        $this->expectException(FuelWatchException::class);
        $this->expectExceptionMessage('Could not connect to FuelWatch.');

        $this->app->make(FuelWatchClient::class)->currentPrice(FuelType::Petrol);
    }

    public function test_a_malformed_body_throws_an_exception(): void
    {
        Http::fake([
            'api.fuelwatch.example/*' => Http::response([
                'fuel_type' => 'petrol',
                'price_per_unit_cents' => 'two euros',
            ]),
        ]);

        $this->expectException(FuelWatchException::class);
        $this->expectExceptionMessage('FuelWatch returned a response that could not be read.');

        $this->app->make(FuelWatchClient::class)->currentPrice(FuelType::Petrol);
    }

    public function test_a_second_call_in_the_same_request_reuses_the_price(): void
    {
        Http::fake([
            'api.fuelwatch.example/*' => Http::response($this->fixture('petrol.json')),
        ]);
        $client = $this->app->make(FuelWatchClient::class);

        $client->currentPrice(FuelType::Petrol);
        $client->currentPrice(FuelType::Petrol);

        Http::assertSentCount(1);
    }

    /**
     * @return array<mixed>
     */
    private function fixture(string $name): array
    {
        $contents = \file_get_contents(\dirname(__DIR__) . '/Fixtures/FuelWatch/' . $name);
        self::assertIsString($contents);

        $decoded = \json_decode($contents, true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($decoded);

        return $decoded;
    }
}
