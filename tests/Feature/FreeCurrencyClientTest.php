<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Data\ExchangeRateData;
use App\Services\FreeCurrency\Exceptions\FreeCurrencyException;
use App\Services\FreeCurrency\FreeCurrencyClient;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

#[CoversClass(FreeCurrencyClient::class)]
#[CoversClass(ExchangeRateData::class)]
#[CoversClass(FreeCurrencyException::class)]
final class FreeCurrencyClientTest extends TestCase
{
    private const string HISTORICAL_URL = 'https://freecurrency.test/v1/historical*';

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-12-10 09:00:00'));
    }

    public function test_it_reads_the_rate_of_the_trade_date_with_the_key_in_a_header(): void
    {
        Http::fake([self::HISTORICAL_URL => Http::response($this->fixture('historical-dkk.json'))]);

        $rate = $this->app->make(FreeCurrencyClient::class)->unitsPerEuro('DKK', CarbonImmutable::parse('2024-07-25'));

        self::assertSame('DKK', $rate->currency);
        self::assertSame('2024-07-25', $rate->date->format('Y-m-d'));
        self::assertSame('7.46250000', $rate->unitsPerEuro);
        Http::assertSent(fn (Request $request): bool => $request->method() === 'GET'
            && $request->url() === 'https://freecurrency.test/v1/historical?date=2024-07-25&base_currency=EUR&currencies=DKK'
        && $request->hasHeader('apikey', 'test-api-key'));
    }

    public function test_the_same_currency_and_day_are_requested_once(): void
    {
        Http::fake([self::HISTORICAL_URL => Http::response($this->fixture('historical-dkk.json'))]);
        $client = $this->app->make(FreeCurrencyClient::class);

        $client->unitsPerEuro('DKK', CarbonImmutable::parse('2024-07-25 10:15:00'));
        $client->unitsPerEuro('DKK', CarbonImmutable::parse('2024-07-25 16:40:00'));

        Http::assertSentCount(1);
    }

    /**
     * @return iterable<string, array{0: int, 1: string}>
     */
    public static function errorStatusProvider(): iterable
    {
        yield 'an invalid key' => [401, 'freecurrencyapi.com responded with HTTP status 401.'];
        yield 'an unknown currency' => [422, 'freecurrencyapi.com responded with HTTP status 422.'];
        yield 'the rate limit' => [429, 'freecurrencyapi.com responded with HTTP status 429.'];
    }

    #[DataProvider('errorStatusProvider')]
    public function test_an_error_status_throws_an_exception(int $status, string $expectedMessage): void
    {
        Http::fake([self::HISTORICAL_URL => Http::response(['message' => 'Error'], $status)]);

        $this->expectException(FreeCurrencyException::class);
        $this->expectExceptionMessage($expectedMessage);

        $this->app->make(FreeCurrencyClient::class)->unitsPerEuro('DKK', CarbonImmutable::parse('2024-07-25'));
    }

    public function test_a_response_without_the_rate_throws_an_exception(): void
    {
        Http::fake([self::HISTORICAL_URL => Http::response(['data' => ['2024-07-24' => ['DKK' => 7.46]]])]);

        $this->expectException(FreeCurrencyException::class);
        $this->expectExceptionMessage('freecurrencyapi.com returned a response that could not be read.');

        $this->app->make(FreeCurrencyClient::class)->unitsPerEuro('DKK', CarbonImmutable::parse('2024-07-25'));
    }

    /**
     * @return iterable<string, array{0: string, 1: string, 2: string}>
     */
    public static function requestNotSentProvider(): iterable
    {
        yield 'a rate of today' => ['DKK', '2026-12-10', 'The DKK rate for 2026-12-10 is not published yet; daily rates are available from the next day.'];
        yield 'not a currency code' => ['dkk', '2024-07-25', '"dkk" is not a currency code.'];
    }

    #[DataProvider('requestNotSentProvider')]
    public function test_a_rate_that_cannot_exist_is_not_requested(string $currency, string $date, string $expectedMessage): void
    {
        Http::fake();

        try {
            $this->app->make(FreeCurrencyClient::class)->unitsPerEuro($currency, CarbonImmutable::parse($date));
            self::fail('The rate should not have been requested.');
        } catch (FreeCurrencyException $exception) {
            self::assertSame($expectedMessage, $exception->getMessage());
        }

        Http::assertNothingSent();
    }

    public function test_a_missing_api_key_sends_no_request(): void
    {
        Http::fake();
        Config::set('services.freecurrency.api_key', '');

        $this->expectException(FreeCurrencyException::class);
        $this->expectExceptionMessage('The freecurrencyapi.com API key is not configured.');

        try {
            $this->app->make(FreeCurrencyClient::class)->unitsPerEuro('DKK', CarbonImmutable::parse('2024-07-25'));
        } finally {
            Http::assertNothingSent();
        }
    }

    /**
     * @return array<mixed>
     */
    private function fixture(string $name): array
    {
        $contents = \file_get_contents(\dirname(__DIR__) . '/Fixtures/FreeCurrency/' . $name);
        self::assertIsString($contents);

        $decoded = \json_decode($contents, true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($decoded);

        return $decoded;
    }
}
