<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Console\Commands\FlagStaleVehiclesCommand;
use App\Jobs\FlagStaleVehiclesJob;
use App\Models\Vehicle;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\TestCase;

#[CoversClass(FlagStaleVehiclesCommand::class)]
#[CoversClass(FlagStaleVehiclesJob::class)]
#[CoversClass(Vehicle::class)]
final class FlagStaleVehiclesTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_command_queues_the_job(): void
    {
        Queue::fake();

        $this->artisan('vehicles:flag-stale')->assertSuccessful();

        Queue::assertPushed(FlagStaleVehiclesJob::class);
    }

    public function test_the_job_only_flags_in_stock_vehicles_listed_longer_than_the_threshold(): void
    {
        $this->freezeSecond();
        $stale = Vehicle::factory()->listedDaysAgo(Vehicle::STALE_AFTER_DAYS + 1)->create();
        $recent = Vehicle::factory()->listedDaysAgo(Vehicle::STALE_AFTER_DAYS - 1)->create();

        $this->app->call([new FlagStaleVehiclesJob(), 'handle']);

        self::assertNotNull($stale->refresh()->stale_since);
        self::assertTrue($stale->stale_since->equalTo(now()));
        self::assertNull($recent->refresh()->stale_since);
    }

    public function test_the_job_leaves_sold_reserved_and_flagged_vehicles_alone(): void
    {
        $sold = Vehicle::factory()->listedDaysAgo(200)->sold()->create();
        $reserved = Vehicle::factory()->listedDaysAgo(200)->reserved()->create();
        $flagged = Vehicle::factory()->stale()->create();
        $originalFlagDate = $flagged->stale_since;

        $this->app->call([new FlagStaleVehiclesJob(), 'handle']);
        $this->app->call([new FlagStaleVehiclesJob(), 'handle']);

        self::assertNull($sold->refresh()->stale_since);
        self::assertNull($reserved->refresh()->stale_since);
        self::assertEquals($originalFlagDate, $flagged->refresh()->stale_since);
    }

    public function test_the_command_is_scheduled_daily_at_three_in_the_morning(): void
    {
        $events = \collect($this->app->make(Schedule::class)->events())
            ->filter(fn (Event $event): bool => \str_contains((string) $event->command, 'vehicles:flag-stale'));

        self::assertCount(1, $events);
        self::assertSame('0 3 * * *', $events->firstOrFail()->expression);
        self::assertTrue($events->firstOrFail()->withoutOverlapping);
    }
}
