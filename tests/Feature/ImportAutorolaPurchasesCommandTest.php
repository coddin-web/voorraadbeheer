<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Console\Commands\ImportAutorolaPurchasesCommand;
use App\Enums\AuctionPlatform;
use App\Models\Lot;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

#[CoversClass(ImportAutorolaPurchasesCommand::class)]
final class ImportAutorolaPurchasesCommandTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->freezeTime();
        Sleep::fake(syncWithCarbon: true);
        Storage::fake('local');
        Config::set('logging.channels.autorola', Config::array('logging.channels.null'));
        Config::set('logging.channels.lots', Config::array('logging.channels.null'));
        $this->app->setLocale('nl');
    }

    public function test_it_imports_the_purchases_of_the_period_as_lots(): void
    {
        $this->fakeAutorola();

        $this->artisan('autorola:import-purchases', ['--from' => '2024-07-25', '--to' => '2024-07-25'])
            ->expectsOutputToContain('opgeslagen: VW Golf 1.5 TSI 150 DSG Life, Petrol, Auto')
            ->expectsOutputToContain('opgeslagen: Skoda Octavia 2.0 TDI 150 DSG Style, Diesel, Auto')
            ->expectsOutputToContain('2 kavels opgeslagen.')
            ->assertSuccessful();

        self::assertSame(
            ['1000001', '1000002'],
            Lot::query()->where('platform', AuctionPlatform::Autorola)->orderBy('external_id')->pluck('external_id')->all(),
        );
    }

    public function test_the_limit_stops_after_that_many_purchases(): void
    {
        $this->fakeAutorola();

        $this->artisan('autorola:import-purchases', ['--from' => '2024-07-25', '--to' => '2024-07-25', '--limit' => '1'])
            ->expectsOutputToContain('1 kavels opgeslagen.')
            ->assertSuccessful();

        self::assertSame(1, Lot::query()->count());
        Http::assertSentCount(7);
    }

    public function test_importing_the_same_period_again_adds_no_duplicates(): void
    {
        $this->fakeAutorola();

        $this->artisan('autorola:import-purchases', ['--from' => '2024-07-25', '--to' => '2024-07-25'])->assertSuccessful();
        $this->artisan('autorola:import-purchases', ['--from' => '2024-07-25', '--to' => '2024-07-25'])->assertSuccessful();

        self::assertSame(2, Lot::query()->count());
    }

    /**
     * @return iterable<string, array{0: array<string, string>, 1: string}>
     */
    public static function invalidOptionsProvider(): iterable
    {
        $periodRequired = 'De opties --from en --to zijn verplicht en moeten een datum zijn in het formaat JJJJ-MM-DD.';

        yield 'no period' => [[], $periodRequired];
        yield 'no end date' => [['--from' => '2024-07-25'], $periodRequired];
        yield 'a date that does not exist' => [['--from' => '2024-02-30', '--to' => '2024-03-01'], $periodRequired];
        yield 'another date format' => [['--from' => '25-07-2024', '--to' => '2024-07-25'], $periodRequired];
        yield 'a reversed period' => [['--from' => '2024-07-26', '--to' => '2024-07-25'], 'De datum bij --from moet op of vóór de datum bij --to liggen.'];
        yield 'a limit of zero' => [['--from' => '2024-07-25', '--to' => '2024-07-25', '--limit' => '0'], 'De optie --limit moet een positief geheel getal zijn.'];
        yield 'a limit that is not a number' => [['--from' => '2024-07-25', '--to' => '2024-07-25', '--limit' => 'all'], 'De optie --limit moet een positief geheel getal zijn.'];
    }

    /**
     * @param array<string, string> $options
     */
    #[DataProvider('invalidOptionsProvider')]
    public function test_invalid_options_fail_without_contacting_autorola(array $options, string $expectedError): void
    {
        Http::fake();

        $this->artisan('autorola:import-purchases', $options)
            ->expectsOutputToContain($expectedError)
            ->assertFailed();

        Http::assertNothingSent();
    }

    public function test_a_failure_halfway_keeps_the_lots_saved_so_far_and_fails_the_command(): void
    {
        $this->fakeAutorola(presentationStatuses: [200, 500]);

        $this->artisan('autorola:import-purchases', ['--from' => '2024-07-25', '--to' => '2024-07-25'])
            ->expectsOutputToContain('Het importeren van aankopen uit Autorola is mislukt na 1 kavels: Autorola responded with HTTP status 500.')
            ->assertFailed();

        self::assertSame(1, Lot::query()->count());
    }

    /**
     * @param list<int> $presentationStatuses
     */
    private function fakeAutorola(array $presentationStatuses = [200, 200, 200, 200]): void
    {
        $presentations = Http::sequence();

        foreach ($presentationStatuses as $status) {
            $presentations->push($status === 200 ? $this->fixture('vehicle-presentation.json') : [], $status);
        }

        Http::fake([
            'https://autorola-api.test/rest/users/jwt' => Http::response($this->fixture('anonymous-jwt.json')),
            'https://autorola-api.test/rest/users/login' => Http::response($this->fixture('login-success.json')),
            'https://autorola-api.test/rest/tradeservice/jwt' => Http::response($this->fixture('trade-service-jwt.json')),
            'https://autorola-trades.test/api/v1/trades/purchases/auction/*' => Http::response($this->fixture('purchase-details.json')),
            'https://autorola-trades.test/api/v1/trades/jwt/vehicledescription/purchases/*' => Http::response($this->fixture('vehicle-description-jwt.json')),
            'https://autorola-trades.test/api/v1/trades/purchases?*' => Http::response($this->fixture('purchases-page.json')),
            'https://autorola-vehicles.test/api/v1/vehiclepresentations/*' => $presentations,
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
