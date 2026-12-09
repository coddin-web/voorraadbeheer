<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\VehicleStatus;
use App\Events\VehicleSoldEvent;
use App\Exceptions\VehicleAlreadySoldException;
use App\Models\Vehicle;
use App\Services\Vehicles\MarkVehicleAsSold;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\TestCase;

#[CoversClass(MarkVehicleAsSold::class)]
#[CoversClass(VehicleSoldEvent::class)]
#[CoversClass(VehicleAlreadySoldException::class)]
final class MarkVehicleAsSoldTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_marks_a_vehicle_as_sold_and_sets_the_sold_date(): void
    {
        Event::fake();
        $this->freezeSecond();
        $vehicle = Vehicle::factory()->create();

        $this->app->make(MarkVehicleAsSold::class)->handle($vehicle);

        $vehicle->refresh();
        self::assertSame(VehicleStatus::Sold, $vehicle->status);
        self::assertNotNull($vehicle->sold_at);
        self::assertTrue($vehicle->sold_at->equalTo(now()));
    }

    public function test_it_dispatches_the_vehicle_sold_event(): void
    {
        Event::fake();
        $vehicle = Vehicle::factory()->create();

        $this->app->make(MarkVehicleAsSold::class)->handle($vehicle);

        Event::assertDispatched(
            VehicleSoldEvent::class,
            fn (VehicleSoldEvent $event): bool => $event->vehicle->is($vehicle),
        );
    }

    public function test_a_sold_vehicle_cannot_be_sold_again(): void
    {
        Event::fake();
        $vehicle = Vehicle::factory()->sold()->create();
        $originalSoldAt = $vehicle->sold_at;

        try {
            $this->app->make(MarkVehicleAsSold::class)->handle($vehicle);
            self::fail('Expected a VehicleAlreadySoldException.');
        } catch (VehicleAlreadySoldException $exception) {
            self::assertStringContainsString($vehicle->stock_number, $exception->getMessage());
        }

        self::assertEquals($originalSoldAt, $vehicle->refresh()->sold_at);
        Event::assertNotDispatched(VehicleSoldEvent::class);
    }
}
