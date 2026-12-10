<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Data\AutorolaSessionData;
use App\Data\PurchasedLotData;
use App\Services\Autorola\AutorolaClient;
use App\Services\Autorola\Exceptions\AutorolaException;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\LazyCollection;
use Illuminate\Support\Sleep;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\TestCase;

#[CoversClass(AutorolaClient::class)]
#[CoversClass(PurchasedLotData::class)]
final class AutorolaPurchasesTest extends TestCase
{
    private const string TRADE_SERVICE_TOKEN_URL = 'https://autorola-api.test/rest/tradeservice/jwt';

    private const string PURCHASES_URL = 'https://autorola-trades.test/api/v1/trades/purchases?*';

    private const string DETAILS_URL = 'https://autorola-trades.test/api/v1/trades/purchases/auction/*';

    private const string VEHICLE_TOKEN_URL = 'https://autorola-trades.test/api/v1/trades/jwt/vehicledescription/purchases/*';

    private const string PRESENTATION_URL = 'https://autorola-vehicles.test/api/v1/vehiclepresentations/*';

    protected function setUp(): void
    {
        parent::setUp();

        $this->freezeTime();
        Sleep::fake(syncWithCarbon: true);
        Config::set('logging.channels.autorola', Config::array('logging.channels.null'));
    }

    public function test_it_reads_one_purchase_through_the_same_requests_as_the_web_app(): void
    {
        $this->fakePurchases([$this->fixture('purchases-page.json')]);

        $purchases = $this->purchases()->take(1)->all();

        self::assertCount(1, $purchases);
        self::assertSame('1000001', $purchases[0]->externalId);
        Http::assertSentCount(5);
        Http::assertSentInOrder([
            fn (Request $request): bool => $request->method() === 'GET'
                && $request->url() === self::TRADE_SERVICE_TOKEN_URL
                && $request->hasHeader('Authorization', 'Bearer test-session-token'),
            fn (Request $request): bool => $request->method() === 'GET'
                && $request->url() === 'https://autorola-trades.test/api/v1/trades/purchases?' . \http_build_query([
                    'locale' => 'en_GB_d3',
                    'trade_date-from' => '2024-07-25',
                    'trade_date-to' => '2024-07-25',
                    'sort-direction' => 'desc',
                    'sort-option' => 'trade_date',
                    'offset' => 0,
                    'limit' => 50,
                ])
                && $request->hasHeader('Authorization', 'Bearer test-trade-service-token')
                && $request->hasHeader('X-Autorola-App-Host', 'www.autorola.nl'),
            fn (Request $request): bool => $request->method() === 'GET'
                && $request->url() === 'https://autorola-trades.test/api/v1/trades/purchases/auction/1000001?locale=en_GB_d3'
                && $request->hasHeader('Authorization', 'Bearer test-trade-service-token'),
            fn (Request $request): bool => $request->method() === 'GET'
                && $request->url() === 'https://autorola-trades.test/api/v1/trades/jwt/vehicledescription/purchases/1000001?locale=en_GB_d3'
                && $request->hasHeader('Authorization', 'Bearer test-trade-service-token'),
            fn (Request $request): bool => $request->method() === 'GET'
                && $request->url() === 'https://autorola-vehicles.test/api/v1/vehiclepresentations/00000000-0000-4000-8000-000000000001/en_GB_d3'
                && $request->hasHeader('Authorization', 'Bearer test-vehicle-description-token')
                && $request->hasHeader('X-Autorola-App-Host', 'www.autorola.nl'),
        ]);
    }

    public function test_nothing_is_requested_until_the_purchases_are_read(): void
    {
        Http::fake();

        $this->purchases();

        Http::assertNothingSent();
    }

    public function test_it_pages_through_the_purchases(): void
    {
        $page = $this->fixture('purchases-page.json');
        self::assertIsArray($page['trades']);
        $this->fakePurchases([
            ['count' => 51, 'trades' => [$page['trades'][0]]],
            ['count' => 51, 'trades' => [$page['trades'][1]]],
        ]);

        $externalIds = $this->purchases()->map(fn (PurchasedLotData $purchase): string => $purchase->externalId)->all();

        self::assertSame(['1000001', '1000002'], $externalIds);
        $offsets = Http::recorded(fn (Request $request): bool => \str_contains($request->url(), 'purchases?'))
            ->map(fn (array $exchange): mixed => $exchange[0]['offset'])
            ->values()
            ->all();
        self::assertSame([0, 50], $offsets);
    }

    public function test_an_unreadable_purchases_list_throws_an_exception(): void
    {
        $this->fakePurchases([['trades' => 'none']]);

        $this->expectException(AutorolaException::class);
        $this->expectExceptionMessage('Autorola returned a response that could not be read.');

        $this->purchases()->all();
    }

    public function test_an_error_status_while_reading_a_vehicle_throws_an_exception(): void
    {
        Http::fake([
            self::TRADE_SERVICE_TOKEN_URL => Http::response($this->fixture('trade-service-jwt.json')),
            self::DETAILS_URL => Http::response($this->fixture('purchase-details.json')),
            self::VEHICLE_TOKEN_URL => Http::response($this->fixture('vehicle-description-jwt.json')),
            self::PURCHASES_URL => Http::response($this->fixture('purchases-page.json')),
            self::PRESENTATION_URL => Http::response(status: 500),
        ]);

        $this->expectException(AutorolaException::class);
        $this->expectExceptionMessage('Autorola responded with HTTP status 500.');

        $this->purchases()->all();
    }

    public function test_an_id_that_does_not_fit_in_a_path_is_never_requested(): void
    {
        $page = $this->fixture('purchases-page.json');
        self::assertIsArray($page['trades']);
        self::assertIsArray($page['trades'][0]);
        $page['trades'][0]['guid'] = '../../rest/users';
        $this->fakePurchases([$page]);

        try {
            $this->purchases()->all();
            self::fail('The purchase should have been rejected.');
        } catch (AutorolaException $exception) {
            self::assertSame('Autorola returned a response that could not be read.', $exception->getMessage());
        }

        Http::assertSentCount(2);
    }

    /**
     * @return LazyCollection<int, PurchasedLotData>
     */
    private function purchases(): LazyCollection
    {
        $session = new AutorolaSessionData(
            userId: 4242,
            token: 'test-session-token',
            expiresAt: CarbonImmutable::parse('2100-01-01'),
        );
        $day = CarbonImmutable::parse('2024-07-25');

        return $this->app->make(AutorolaClient::class)->purchases($session, $day, $day);
    }

    /**
     * @param list<array<mixed>> $pages
     */
    private function fakePurchases(array $pages): void
    {
        $sequence = Http::sequence();

        foreach ($pages as $page) {
            $sequence->push($page);
        }

        Http::fake([
            self::TRADE_SERVICE_TOKEN_URL => Http::response($this->fixture('trade-service-jwt.json')),
            self::DETAILS_URL => Http::response($this->fixture('purchase-details.json')),
            self::VEHICLE_TOKEN_URL => Http::response($this->fixture('vehicle-description-jwt.json')),
            self::PURCHASES_URL => $sequence,
            self::PRESENTATION_URL => Http::response($this->fixture('vehicle-presentation.json')),
        ]);
    }

    /**
     * @return array<mixed>
     */
    private function fixture(string $name): array
    {
        $contents = \file_get_contents(\dirname(__DIR__) . '/Fixtures/Autorola/' . $name);
        self::assertIsString($contents);

        $decoded = \json_decode($contents, true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($decoded);

        return $decoded;
    }
}
