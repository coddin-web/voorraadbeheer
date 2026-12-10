<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Data\PurchasedLotData;
use App\Enums\AuctionPlatform;
use App\Services\Autorola\Exceptions\AutorolaException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

#[CoversClass(PurchasedLotData::class)]
#[CoversClass(AutorolaException::class)]
final class PurchasedLotDataTest extends TestCase
{
    public function test_it_maps_an_autorola_purchase(): void
    {
        $purchase = PurchasedLotData::fromAutorolaResponse(
            $this->trade(),
            $this->fixture('purchase-details.json'),
            $this->fixture('vehicle-presentation.json'),
        );

        self::assertSame(AuctionPlatform::Autorola, $purchase->platform);
        self::assertSame('1000001', $purchase->externalId);
        self::assertSame('VW Golf', $purchase->title);
        self::assertSame('1.5 TSI 150 DSG Life, Petrol, Auto', $purchase->subtitle);
        self::assertSame('VOLKSWAGEN', $purchase->make);
        self::assertSame('GOLF', $purchase->model);
        self::assertSame(2021, $purchase->buildYear);
        self::assertSame(38_003, $purchase->mileageKm);
        self::assertSame(2_544_600, $purchase->originalPriceCents);
        self::assertSame('EUR', $purchase->originalCurrency);
        self::assertSame('2024-07-25', $purchase->tradeDate->format('Y-m-d'));
        self::assertSame('2024-07-25T08:15:00+00:00', $purchase->closesAt->toIso8601String());
    }

    /**
     * @return iterable<string, array{0: string|null, 1: int|null, 2: string|null}>
     */
    public static function amountProvider(): iterable
    {
        yield 'euros with a thousands separator' => ['EUR 25,446', 2_544_600, 'EUR'];
        yield 'Danish kroner' => ['DKK 189,500', 18_950_000, 'DKK'];
        yield 'below a thousand' => ['EUR 950', 95_000, 'EUR'];
        yield 'one decimal' => ['SEK 1,234,567.5', 123_456_750, 'SEK'];
        yield 'two decimals' => ['HUF 12,345,678.90', 1_234_567_890, 'HUF'];
        yield 'no amount' => [null, null, null];
    }

    #[DataProvider('amountProvider')]
    public function test_it_reads_the_amount_in_its_own_currency(?string $amount, ?int $expectedCents, ?string $expectedCurrency): void
    {
        $purchase = PurchasedLotData::fromAutorolaResponse(
            $this->trade(),
            ['amount' => $amount],
            $this->fixture('vehicle-presentation.json'),
        );

        self::assertSame($expectedCents, $purchase->originalPriceCents);
        self::assertSame($expectedCurrency, $purchase->originalCurrency);
    }

    /**
     * @return iterable<string, array{0: string, 1: string, 2: string}>
     */
    public static function tradeTimeProvider(): iterable
    {
        yield 'summer time' => ['July 25 2024 - 10:15 CEST', '2024-07-25', '2024-07-25T08:15:00+00:00'];
        yield 'winter time' => ['January 5 2025 - 23:30 CET', '2025-01-05', '2025-01-05T22:30:00+00:00'];
        yield 'after midnight, before midnight in UTC' => ['July 25 2024 - 01:30 CEST', '2024-07-25', '2024-07-24T23:30:00+00:00'];
    }

    #[DataProvider('tradeTimeProvider')]
    public function test_the_trade_date_is_the_local_day_and_the_closing_time_is_utc(string $tradedAt, string $expectedTradeDate, string $expectedClosesAt): void
    {
        $trade = $this->trade();
        $trade['date']['long'] = $tradedAt;

        $purchase = PurchasedLotData::fromAutorolaResponse($trade, [], []);

        self::assertSame($expectedTradeDate, $purchase->tradeDate->format('Y-m-d'));
        self::assertSame($expectedClosesAt, $purchase->closesAt->toIso8601String());
    }

    public function test_missing_vehicle_details_stay_empty(): void
    {
        $presentation = $this->fixture('vehicle-presentation.json');
        $presentation['vehicleDescription']['sections']['condition']['mileage']['unit']['value'] = 'MILES';
        unset($presentation['vehicleDescription']['sections']['basic'], $presentation['vehicleDescription']['sections']['registrationData']);

        $purchase = PurchasedLotData::fromAutorolaResponse($this->trade(), [], $presentation);

        self::assertNull($purchase->make);
        self::assertNull($purchase->model);
        self::assertNull($purchase->buildYear);
        self::assertNull($purchase->mileageKm);
    }

    public function test_without_a_model_year_the_build_year_is_the_year_of_first_registration(): void
    {
        $presentation = $this->fixture('vehicle-presentation.json');
        unset($presentation['vehicleDescription']['sections']['basic']['modelYear']);

        $purchase = PurchasedLotData::fromAutorolaResponse($this->trade(), [], $presentation);

        self::assertSame(2020, $purchase->buildYear);
    }

    /**
     * @return iterable<string, array{0: array<string, mixed>, 1: array<string, mixed>}>
     */
    public static function malformedPurchaseProvider(): iterable
    {
        yield 'no id' => [['enrollId' => null], []];
        yield 'no title' => [['carHeading' => ' '], []];
        yield 'an unreadable trade date' => [['date' => ['long' => '25-07-2024']], []];
        yield 'an amount in another format' => [[], ['amount' => 'EUR 25.446,00']];
    }

    /**
     * @param array<string, mixed> $tradeChanges
     * @param array<string, mixed> $details
     */
    #[DataProvider('malformedPurchaseProvider')]
    public function test_a_purchase_without_the_required_fields_throws_an_exception(array $tradeChanges, array $details): void
    {
        $this->expectException(AutorolaException::class);
        $this->expectExceptionMessage('Autorola returned a response that could not be read.');

        PurchasedLotData::fromAutorolaResponse(\array_replace($this->trade(), $tradeChanges), $details, []);
    }

    /**
     * @return array<string, mixed>
     */
    private function trade(): array
    {
        $trades = $this->fixture('purchases-page.json')['trades'];
        self::assertIsArray($trades);
        self::assertIsArray($trades[0]);

        return $trades[0];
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
