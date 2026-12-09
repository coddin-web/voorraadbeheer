<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Branch;
use App\Models\Lot;
use App\Models\User;
use App\Models\Vehicle;
use Database\Seeders\BranchSeeder;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\UserSeeder;
use Database\Seeders\VehicleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\TestCase;

#[CoversClass(DatabaseSeeder::class)]
#[CoversClass(BranchSeeder::class)]
#[CoversClass(UserSeeder::class)]
#[CoversClass(VehicleSeeder::class)]
final class DatabaseSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_seeds_the_demo_data(): void
    {
        $this->seed(DatabaseSeeder::class);

        self::assertSame(3, Branch::query()->count());
        self::assertSame(50, Vehicle::query()->count());
        self::assertSame(6, Vehicle::query()->staleCandidates(now())->count());
        self::assertSame(0, Lot::query()->count());
        self::assertSame(
            [
                'admin@voorraadbeheer.test' => UserRole::Admin,
                'manager@voorraadbeheer.test' => UserRole::Manager,
                'verkoper@voorraadbeheer.test' => UserRole::Salesperson,
            ],
            User::query()->orderBy('id')->get()->mapWithKeys(fn (User $user): array => [$user->email => $user->role])->all(),
        );
    }

    public function test_seeding_twice_from_a_fresh_database_gives_identical_vehicles(): void
    {
        $this->seed(DatabaseSeeder::class);
        $first = $this->vehicleFingerprint();

        $this->artisan('migrate:fresh', ['--seed' => true]);

        self::assertSame($first, $this->vehicleFingerprint());
        self::assertSame('VH-0001', $first[0]['stock_number']);
        self::assertSame('VH-0050', $first[49]['stock_number']);
    }

    /**
     * @return list<array{stock_number: string, make: string, model: string}>
     */
    private function vehicleFingerprint(): array
    {
        return Vehicle::query()
            ->orderBy('stock_number')
            ->get()
            ->map(fn (Vehicle $vehicle): array => [
                'stock_number' => $vehicle->stock_number,
                'make' => $vehicle->make,
                'model' => $vehicle->model,
            ])
            ->values()
            ->all();
    }
}
