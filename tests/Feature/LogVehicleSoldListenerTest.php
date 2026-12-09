<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Events\VehicleSoldEvent;
use App\Listeners\LogVehicleSoldListener;
use App\Models\Branch;
use App\Models\Vehicle;
use App\Services\Loggers\VehicleLogger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Mockery;
use PHPUnit\Framework\Attributes\CoversClass;
use Psr\Log\LoggerInterface;
use Tests\TestCase;

#[CoversClass(LogVehicleSoldListener::class)]
#[CoversClass(VehicleLogger::class)]
final class LogVehicleSoldListenerTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_writes_the_sale_to_the_vehicles_channel(): void
    {
        $branch = Branch::factory()->create(['name' => 'Vestiging Test']);
        $vehicle = Vehicle::factory()->for($branch)->create(['stock_number' => 'VH-0042']);

        $logger = Mockery::mock(LoggerInterface::class);
        $logger->expects('info')->with('Vehicle VH-0042 sold at branch Vestiging Test.');
        Log::shouldReceive('channel')->once()->with('vehicles')->andReturn($logger);

        $this->app->make(LogVehicleSoldListener::class)->handle(new VehicleSoldEvent($vehicle));
    }
}
