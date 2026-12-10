<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Jobs\ImportAutorolaPurchaseJob;
use App\Jobs\SyncAutorolaPurchasesJob;
use App\Notifications\FailureNotification;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use Mockery;
use PHPUnit\Framework\Attributes\CoversClass;
use Psr\Log\LoggerInterface;
use Tests\TestCase;

#[CoversClass(SyncAutorolaPurchasesJob::class)]
final class SyncAutorolaPurchasesJobTest extends TestCase
{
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

        $this->travelTo(CarbonImmutable::parse('2026-12-10 05:00:00'));
        Sleep::fake(syncWithCarbon: true);
        Storage::fake('local');
        Queue::fake();
        $logger = Mockery::mock(LoggerInterface::class);
        $logger->allows('info')->andReturnUsing(function (string $message): void {
            $this->infoMessages[] = $message;
        });
        $logger->allows('error')->andReturnUsing(function (string $message): void {
            $this->errorMessages[] = $message;
        });
        Log::shouldReceive('channel')->with('autorola')->andReturn($logger);
        Log::shouldReceive('error')->andReturnNull();
        Notification::fake();
    }

    public function test_it_queues_one_import_per_purchase_one_minute_apart(): void
    {
        Config::set('services.autorola.import_delay_max_minutes', 1);
        $this->fakeAutorola();

        $this->app->call([new SyncAutorolaPurchasesJob('2024-07-25', '2024-07-25'), 'handle']);
        $queuedAt = CarbonImmutable::now();

        $imports = Queue::pushed(ImportAutorolaPurchaseJob::class)->values();
        self::assertCount(2, $imports);
        self::assertSame(1_000_001, $imports[0]->trade['enrollId']);
        self::assertSame(1_000_002, $imports[1]->trade['enrollId']);
        self::assertEquals($queuedAt->addMinute(), $imports[0]->delay);
        self::assertEquals($queuedAt->addMinutes(2), $imports[1]->delay);
        self::assertContains(
            'Found 2 purchases traded from 2024-07-25 to 2024-07-25; queued 2 imports, 1 to 1 minute(s) apart, the last at 2026-12-10 05:02 UTC.',
            $this->infoMessages,
        );
    }

    public function test_each_import_starts_one_to_three_minutes_after_the_previous_one(): void
    {
        $this->fakeAutorola();

        $this->app->call([new SyncAutorolaPurchasesJob('2024-07-25', '2024-07-25'), 'handle']);
        $previousStart = CarbonImmutable::now();

        $imports = Queue::pushed(ImportAutorolaPurchaseJob::class)->values();
        self::assertCount(2, $imports);

        foreach ($imports as $import) {
            self::assertInstanceOf(CarbonImmutable::class, $import->delay);
            $gapSeconds = $previousStart->diffInSeconds($import->delay);
            self::assertGreaterThanOrEqual(60, $gapSeconds);
            self::assertLessThanOrEqual(180, $gapSeconds);
            $previousStart = $import->delay;
        }
    }

    public function test_the_limit_queues_only_that_many_imports(): void
    {
        $this->fakeAutorola();

        $this->app->call([new SyncAutorolaPurchasesJob('2024-07-25', '2024-07-25', 1), 'handle']);

        Queue::assertPushed(ImportAutorolaPurchaseJob::class, 1);
    }

    public function test_a_period_without_purchases_queues_nothing(): void
    {
        $this->fakeAutorola(['count' => 0, 'trades' => []]);

        $this->app->call([new SyncAutorolaPurchasesJob('2026-12-01', '2026-12-10'), 'handle']);

        Queue::assertNothingPushed();
        self::assertContains('Found no purchases traded from 2026-12-01 to 2026-12-10.', $this->infoMessages);
    }

    public function test_a_rejected_login_fails_the_job_without_a_retry(): void
    {
        Http::fake([
            'https://autorola-api.test/rest/users/jwt' => Http::response($this->fixture('anonymous-jwt.json')),
            'https://autorola-api.test/rest/users/login' => Http::response(status: 401),
        ]);
        $job = (new SyncAutorolaPurchasesJob('2024-07-25', '2024-07-25'))->withFakeQueueInteractions();

        $this->app->call([$job, 'handle']);

        $job->assertFailed();
        Queue::assertNothingPushed();
    }

    public function test_a_failed_job_is_logged(): void
    {
        (new SyncAutorolaPurchasesJob('2024-07-25', '2024-07-25'))->failed(new \RuntimeException('Autorola responded with HTTP status 503.'));

        self::assertSame(['Reading the Autorola purchases from 2024-07-25 to 2024-07-25 failed: Autorola responded with HTTP status 503.'], $this->errorMessages);
        Notification::assertSentOnDemand(FailureNotification::class);
    }

    /**
     * @param array<mixed>|null $page
     */
    private function fakeAutorola(?array $page = null): void
    {
        Http::fake([
            'https://autorola-api.test/rest/users/jwt' => Http::response($this->fixture('anonymous-jwt.json')),
            'https://autorola-api.test/rest/users/login' => Http::response($this->fixture('login-success.json')),
            'https://autorola-api.test/rest/tradeservice/jwt' => Http::response($this->fixture('trade-service-jwt.json')),
            'https://autorola-trades.test/api/v1/trades/purchases?*' => Http::response($page ?? $this->fixture('purchases-page.json')),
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
