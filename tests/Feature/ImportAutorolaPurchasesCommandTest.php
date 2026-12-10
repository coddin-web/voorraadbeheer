<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Console\Commands\ImportAutorolaPurchasesCommand;
use App\Jobs\SyncAutorolaPurchasesJob;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

#[CoversClass(ImportAutorolaPurchasesCommand::class)]
final class ImportAutorolaPurchasesCommandTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        Http::fake();
        $this->app->setLocale('nl');
    }

    public function test_it_queues_the_import_of_the_period(): void
    {
        $this->artisan('autorola:import-purchases', ['--from' => '2024-07-25', '--to' => '2026-12-10'])
            ->expectsOutputToContain('De import van de Autorola-aankopen van 2024-07-25 tot en met 2026-12-10 is ingepland.')
            ->expectsOutputToContain('Elke aankoop wordt 1 tot 3 minuten na de vorige opgehaald.')
            ->assertSuccessful();

        Queue::assertPushed(
            SyncAutorolaPurchasesJob::class,
            fn (SyncAutorolaPurchasesJob $job): bool => $job->from === '2024-07-25' && $job->to === '2026-12-10' && $job->limit === null,
        );
        Http::assertNothingSent();
    }

    public function test_the_limit_is_passed_to_the_job(): void
    {
        $this->artisan('autorola:import-purchases', ['--from' => '2024-07-25', '--to' => '2024-07-25', '--limit' => '1'])->assertSuccessful();

        Queue::assertPushed(SyncAutorolaPurchasesJob::class, fn (SyncAutorolaPurchasesJob $job): bool => $job->limit === 1);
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
    public function test_invalid_options_queue_nothing(array $options, string $expectedError): void
    {
        $this->artisan('autorola:import-purchases', $options)
            ->expectsOutputToContain($expectedError)
            ->assertFailed();

        Queue::assertNothingPushed();
    }

    public function test_the_whole_history_is_imported_every_morning_at_six_in_amsterdam(): void
    {
        $events = \collect($this->app->make(Schedule::class)->events())
            ->filter(fn (Event $event): bool => \str_contains((string) $event->command, 'autorola:import-purchases'));

        self::assertCount(1, $events);
        $event = $events->firstOrFail();
        self::assertSame('0 6 * * *', $event->expression);
        self::assertSame('Europe/Amsterdam', $event->timezone);
        self::assertTrue($event->withoutOverlapping);
        self::assertStringContainsString("--from='2024-07-25'", (string) $event->command);
        self::assertStringContainsString(\sprintf("--to='%s'", \now('Europe/Amsterdam')->format('Y-m-d')), (string) $event->command);
    }
}
