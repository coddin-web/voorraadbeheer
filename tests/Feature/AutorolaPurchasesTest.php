<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Data\AutorolaSessionData;
use App\Data\PurchasedLotData;
use App\Services\Autorola\AutorolaClient;
use App\Services\Autorola\AutorolaSessionStore;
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

    public function test_the_purchase_list_only_reads_the_list_and_keeps_what_an_import_needs(): void
    {
        $this->fakeAutorola([$this->fixture('purchases-page.json')]);

        $trades = $this->purchaseList()->all();

        self::assertCount(2, $trades);
        $keys = \array_keys($trades[0]);
        \sort($keys);
        self::assertSame(['carHeading', 'carSubHeading', 'date', 'enrollId', 'guid'], $keys);
        self::assertSame(1_000_001, $trades[0]['enrollId']);
        Http::assertSentCount(2);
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
        ]);
    }

    public function test_nothing_is_requested_until_the_list_is_read(): void
    {
        Http::fake();

        $this->purchaseList();

        Http::assertNothingSent();
    }

    public function test_it_pages_through_the_purchases(): void
    {
        $page = $this->fixture('purchases-page.json');
        self::assertIsArray($page['trades']);
        $this->fakeAutorola([
            ['count' => 51, 'trades' => [$page['trades'][0]]],
            ['count' => 51, 'trades' => [$page['trades'][1]]],
        ]);

        $enrollIds = $this->purchaseList()->map(fn (array $trade): mixed => $trade['enrollId'])->all();

        self::assertSame([1_000_001, 1_000_002], $enrollIds);
        $offsets = Http::recorded(fn (Request $request): bool => \str_contains($request->url(), 'purchases?'))
            ->map(fn (array $exchange): mixed => $exchange[0]['offset'])
            ->values()
            ->all();
        self::assertSame([0, 50], $offsets);
    }

    public function test_an_unreadable_purchases_list_throws_an_exception(): void
    {
        $this->fakeAutorola([['trades' => 'none']]);

        $this->expectException(AutorolaException::class);
        $this->expectExceptionMessage('Autorola returned a response that could not be read.');

        $this->purchaseList()->all();
    }

    public function test_an_id_that_does_not_fit_in_a_path_is_rejected_in_the_list(): void
    {
        $page = $this->fixture('purchases-page.json');
        self::assertIsArray($page['trades']);
        self::assertIsArray($page['trades'][0]);
        $page['trades'][0]['guid'] = '../../rest/users';
        $this->fakeAutorola([$page]);

        $this->expectException(AutorolaException::class);
        $this->expectExceptionMessage('Autorola returned a response that could not be read.');

        $this->purchaseList()->all();
    }

    public function test_it_reads_one_purchase_through_the_same_requests_as_the_web_app(): void
    {
        $this->fakeAutorola([]);

        $purchase = $this->app->make(AutorolaClient::class)->purchase($this->autorolaSession(), $this->trade());

        self::assertSame('1000001', $purchase->externalId);
        self::assertSame('VOLKSWAGEN', $purchase->make);
        Http::assertSentCount(4);
        Http::assertSentInOrder([
            fn (Request $request): bool => $request->url() === self::TRADE_SERVICE_TOKEN_URL
                && $request->hasHeader('Authorization', 'Bearer test-session-token'),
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

    public function test_an_error_status_while_reading_a_vehicle_throws_an_exception(): void
    {
        Http::fake([
            self::TRADE_SERVICE_TOKEN_URL => Http::response($this->fixture('trade-service-jwt.json')),
            self::DETAILS_URL => Http::response($this->fixture('purchase-details.json')),
            self::VEHICLE_TOKEN_URL => Http::response($this->fixture('vehicle-description-jwt.json')),
            self::PRESENTATION_URL => Http::response(status: 500),
        ]);

        $this->expectException(AutorolaException::class);
        $this->expectExceptionMessage('Autorola responded with HTTP status 500.');

        $this->app->make(AutorolaClient::class)->purchase($this->autorolaSession(), $this->trade());
    }

    public function test_a_refused_trade_service_token_forgets_the_stored_session(): void
    {
        Http::fake([self::TRADE_SERVICE_TOKEN_URL => Http::response(status: 401)]);
        $sessionStore = $this->app->make(AutorolaSessionStore::class);
        $sessionStore->put($this->autorolaSession());

        try {
            $this->app->make(AutorolaClient::class)->purchase($this->autorolaSession(), $this->trade());
            self::fail('The purchase should not have been read.');
        } catch (AutorolaException $exception) {
            self::assertSame('Autorola responded with HTTP status 401.', $exception->getMessage());
        }

        self::assertNull($sessionStore->get());
    }

    /**
     * @return LazyCollection<int, array<string, mixed>>
     */
    private function purchaseList(): LazyCollection
    {
        $day = CarbonImmutable::parse('2024-07-25');

        return $this->app->make(AutorolaClient::class)->purchaseList($this->autorolaSession(), $day, $day);
    }

    private function autorolaSession(): AutorolaSessionData
    {
        return new AutorolaSessionData(
            userId: 4242,
            token: 'test-session-token',
            expiresAt: CarbonImmutable::parse('2100-01-01'),
        );
    }

    /**
     * @return array<mixed>
     */
    private function trade(): array
    {
        $trades = $this->fixture('purchases-page.json')['trades'];
        self::assertIsArray($trades);
        self::assertIsArray($trades[0]);

        return $trades[0];
    }

    /**
     * @param list<array<mixed>> $pages
     */
    private function fakeAutorola(array $pages): void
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
