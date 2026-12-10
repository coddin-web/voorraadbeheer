<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Data\AutorolaSessionData;
use App\Jobs\ImportAutorolaPurchaseJob;
use App\Models\Lot;
use App\Notifications\FailureNotification;
use App\Services\Autorola\AutorolaSessionStore;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use Mockery;
use PHPUnit\Framework\Attributes\CoversClass;
use Psr\Log\LoggerInterface;
use Tests\TestCase;

#[CoversClass(ImportAutorolaPurchaseJob::class)]
final class ImportAutorolaPurchaseJobTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @var list<string>
     */
    private array $infoMessages = [];

    /**
     * @var list<string>
     */
    private array $errorMessages = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->freezeTime();
        Sleep::fake(syncWithCarbon: true);
        Storage::fake('local');
        $logger = Mockery::mock(LoggerInterface::class);
        $logger->allows('info')->andReturnUsing(function (string $message): void {
            $this->infoMessages[] = $message;
        });
        $logger->allows('warning');
        $logger->allows('error')->andReturnUsing(function (string $message): void {
            $this->errorMessages[] = $message;
        });
        Log::shouldReceive('channel')->andReturn($logger);
        Log::shouldReceive('error')->andReturnNull();
        Notification::fake();
    }

    public function test_a_new_purchase_is_stored_as_a_lot(): void
    {
        $this->storeSession();
        $this->fakeAutorola([$this->fixture('vehicle-presentation.json')]);

        $this->app->call([new ImportAutorolaPurchaseJob($this->trade()), 'handle']);

        $lot = Lot::query()->sole();
        self::assertSame('1000001', $lot->external_id);
        self::assertSame('Volkswagen', $lot->make);
        self::assertNotNull($lot->synced_at);
        self::assertContains(\sprintf('Autorola 1000001: created lot %d.', $lot->id), $this->infoMessages);
        Http::assertSentCount(4);
    }

    public function test_a_correction_on_autorola_updates_the_lot_and_logs_what_changed(): void
    {
        $this->storeSession();
        $corrected = $this->fixture('vehicle-presentation.json');
        $corrected['vehicleDescription']['sections']['condition']['mileage']['amount']['value'] = 40_000;
        $this->fakeAutorola([$this->fixture('vehicle-presentation.json'), $corrected]);

        $this->app->call([new ImportAutorolaPurchaseJob($this->trade()), 'handle']);
        $this->app->call([new ImportAutorolaPurchaseJob($this->trade()), 'handle']);

        $lot = Lot::query()->sole();
        self::assertSame(40_000, $lot->mileage_km);
        self::assertContains(\sprintf('Autorola 1000001: updated lot %d: mileage_km 38003 → 40000.', $lot->id), $this->infoMessages);
    }

    public function test_an_unchanged_purchase_only_confirms_the_lot(): void
    {
        $this->storeSession();
        $this->fakeAutorola([$this->fixture('vehicle-presentation.json'), $this->fixture('vehicle-presentation.json')]);

        $this->app->call([new ImportAutorolaPurchaseJob($this->trade()), 'handle']);
        $this->travel(1)->day();
        $this->app->call([new ImportAutorolaPurchaseJob($this->trade()), 'handle']);

        $lot = Lot::query()->sole();
        self::assertNotNull($lot->created_at);
        self::assertTrue($lot->synced_at?->isAfter($lot->created_at->addHours(23)));
        self::assertContains(\sprintf('Autorola 1000001: lot %d unchanged.', $lot->id), $this->infoMessages);
    }

    public function test_a_rejected_login_fails_the_job_without_a_retry(): void
    {
        Http::fake([
            'https://autorola-api.test/rest/users/jwt' => Http::response($this->fixture('anonymous-jwt.json')),
            'https://autorola-api.test/rest/users/login' => Http::response(status: 401),
        ]);
        $job = (new ImportAutorolaPurchaseJob($this->trade()))->withFakeQueueInteractions();

        $this->app->call([$job, 'handle']);

        $job->assertFailed();
        self::assertSame(0, Lot::query()->count());
    }

    public function test_a_failed_import_is_logged_with_the_purchase(): void
    {
        (new ImportAutorolaPurchaseJob($this->trade()))->failed(new \RuntimeException('Autorola responded with HTTP status 500.', 500));

        self::assertSame(['Importing Autorola purchase 1000001 failed: Autorola responded with HTTP status 500.'], $this->errorMessages);
        Notification::assertSentOnDemand(
            FailureNotification::class,
            fn (FailureNotification $notification): bool => $notification->failure->statusCode === 500,
        );
    }

    private function storeSession(): void
    {
        $this->app->make(AutorolaSessionStore::class)->put(new AutorolaSessionData(
            userId: 4242,
            token: 'test-session-token',
            expiresAt: CarbonImmutable::now()->addWeek(),
        ));
    }

    /**
     * @param list<array<mixed>> $presentations
     */
    private function fakeAutorola(array $presentations): void
    {
        $sequence = Http::sequence();

        foreach ($presentations as $presentation) {
            $sequence->push($presentation);
        }

        Http::fake([
            'https://autorola-api.test/rest/tradeservice/jwt' => Http::response($this->fixture('trade-service-jwt.json')),
            'https://autorola-trades.test/api/v1/trades/purchases/auction/*' => Http::response($this->fixture('purchase-details.json')),
            'https://autorola-trades.test/api/v1/trades/jwt/vehicledescription/purchases/*' => Http::response($this->fixture('vehicle-description-jwt.json')),
            'https://autorola-vehicles.test/api/v1/vehiclepresentations/*' => $sequence,
        ]);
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
