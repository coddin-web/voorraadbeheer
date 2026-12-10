<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Data\ExchangeRateData;
use App\Data\PurchasedLotData;
use App\Enums\AuctionPlatform;
use App\Models\Lot;
use App\Services\Loggers\LotLogger;
use App\Services\Lots\NormalizeMake;
use App\Services\Lots\SavePurchasedLot;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Mockery;
use PHPUnit\Framework\Attributes\CoversClass;
use Psr\Log\LoggerInterface;
use Tests\TestCase;

#[CoversClass(SavePurchasedLot::class)]
#[CoversClass(ExchangeRateData::class)]
#[CoversClass(LotLogger::class)]
#[CoversClass(NormalizeMake::class)]
final class SavePurchasedLotTest extends TestCase
{
    use RefreshDatabase;

    private const string HISTORICAL_URL = 'https://freecurrency.test/v1/historical*';

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-12-10 09:00:00'));
        Config::set('logging.channels.lots', Config::array('logging.channels.null'));
    }

    public function test_a_purchase_in_euros_is_stored_without_asking_for_a_rate(): void
    {
        Http::fake();

        $lot = $this->app->make(SavePurchasedLot::class)->handle($this->purchase(2_544_600, 'EUR'));

        self::assertSame(AuctionPlatform::Autorola, $lot->platform);
        self::assertSame('1000001', $lot->external_id);
        self::assertSame('Volkswagen GOLF', $lot->title);
        self::assertSame('1.5 TSI 150 DSG Life, Petrol, Auto', $lot->subtitle);
        self::assertSame('Volkswagen', $lot->make);
        self::assertSame('GOLF', $lot->model);
        self::assertSame(2021, $lot->build_year);
        self::assertSame(38_003, $lot->mileage_km);
        self::assertNull($lot->starting_price_cents);
        self::assertSame(2_544_600, $lot->purchase_price_cents);
        self::assertSame(2_544_600, $lot->original_purchase_price_cents);
        self::assertSame('EUR', $lot->original_currency);
        self::assertSame('1.00000000', $lot->exchange_rate);
        self::assertSame('2024-07-25', $lot->exchange_rate_date?->format('Y-m-d'));
        self::assertSame('2024-07-25 08:15:00', $lot->closes_at?->format('Y-m-d H:i:s'));
        Http::assertNothingSent();
    }

    public function test_a_purchase_in_another_currency_is_converted_at_the_rate_of_the_trade_date(): void
    {
        Http::fake([self::HISTORICAL_URL => Http::response(['data' => ['2024-07-25' => ['DKK' => 7.4625]]])]);

        $lot = $this->app->make(SavePurchasedLot::class)->handle($this->purchase(18_950_000, 'DKK'));
        $lot->refresh();

        self::assertSame(2_539_363, $lot->purchase_price_cents);
        self::assertSame(18_950_000, $lot->original_purchase_price_cents);
        self::assertSame('DKK', $lot->original_currency);
        self::assertSame('7.46250000', $lot->exchange_rate);
        self::assertSame('2024-07-25', $lot->exchange_rate_date?->format('Y-m-d'));
        Http::assertSentCount(1);
    }

    public function test_without_a_rate_the_lot_is_stored_without_a_price_in_euros(): void
    {
        Http::fake([self::HISTORICAL_URL => Http::response(['message' => 'Too Many Requests'], 429)]);
        $logger = Mockery::mock(LoggerInterface::class);
        $logger->expects('warning')->withArgs(
            fn (string $message): bool => \str_starts_with($message, 'No exchange rate for autorola 1000001 DKK on 2024-07-25')
                && \str_ends_with($message, 'freecurrencyapi.com responded with HTTP status 429.'),
        );
        Log::shouldReceive('channel')->once()->with('lots')->andReturn($logger);

        $lot = $this->app->make(SavePurchasedLot::class)->handle($this->purchase(18_950_000, 'DKK'));

        self::assertNull($lot->purchase_price_cents);
        self::assertNull($lot->exchange_rate);
        self::assertNull($lot->exchange_rate_date);
        self::assertSame(18_950_000, $lot->original_purchase_price_cents);
        self::assertSame('DKK', $lot->original_currency);
    }

    public function test_every_save_records_when_the_lot_was_synced(): void
    {
        Http::fake();

        $lot = $this->app->make(SavePurchasedLot::class)->handle($this->purchase(2_544_600, 'EUR'));

        self::assertSame(CarbonImmutable::now()->format('Y-m-d H:i:s'), $lot->synced_at?->format('Y-m-d H:i:s'));
    }

    public function test_a_rate_the_lot_already_has_is_reused_without_a_request(): void
    {
        Http::fake();
        Lot::factory()->create([
            'platform' => AuctionPlatform::Autorola,
            'external_id' => '1000001',
            'original_currency' => 'DKK',
            'exchange_rate' => '7.46250000',
            'exchange_rate_date' => '2024-07-25',
        ]);

        $lot = $this->app->make(SavePurchasedLot::class)->handle($this->purchase(18_950_000, 'DKK'));

        self::assertSame(2_539_363, $lot->purchase_price_cents);
        self::assertSame('7.46250000', $lot->exchange_rate);
        self::assertSame(1, Lot::query()->count());
        Http::assertNothingSent();
    }

    public function test_saving_the_same_purchase_again_updates_the_lot(): void
    {
        Http::fake();
        $savePurchasedLot = $this->app->make(SavePurchasedLot::class);

        $first = $savePurchasedLot->handle($this->purchase(null, null));
        $second = $savePurchasedLot->handle($this->purchase(2_544_600, 'EUR'));

        self::assertSame($first->id, $second->id);
        self::assertSame(1, Lot::query()->count());
        self::assertSame(2_544_600, $second->refresh()->purchase_price_cents);
    }

    public function test_a_purchase_without_a_price_stores_no_price(): void
    {
        Http::fake();

        $lot = $this->app->make(SavePurchasedLot::class)->handle($this->purchase(null, null));

        self::assertNull($lot->purchase_price_cents);
        self::assertNull($lot->original_purchase_price_cents);
        self::assertNull($lot->exchange_rate);
        Http::assertNothingSent();
    }

    public function test_without_a_make_or_model_the_title_is_the_heading_of_the_platform(): void
    {
        Http::fake();

        $lot = $this->app->make(SavePurchasedLot::class)->handle($this->purchase(2_544_600, 'EUR', model: null));

        self::assertSame('VW Golf', $lot->title);
        self::assertSame('Volkswagen', $lot->make);
    }

    private function purchase(
        ?int $originalPriceCents,
        ?string $originalCurrency,
        ?string $make = 'VOLKSWAGEN',
        ?string $model = 'GOLF',
    ): PurchasedLotData {
        return new PurchasedLotData(
            platform: AuctionPlatform::Autorola,
            externalId: '1000001',
            title: 'VW Golf',
            subtitle: '1.5 TSI 150 DSG Life, Petrol, Auto',
            make: $make,
            model: $model,
            buildYear: 2021,
            mileageKm: 38_003,
            originalPriceCents: $originalPriceCents,
            originalCurrency: $originalCurrency,
            tradeDate: CarbonImmutable::parse('2024-07-25'),
            closesAt: CarbonImmutable::parse('2024-07-25 08:15:00'),
        );
    }
}
