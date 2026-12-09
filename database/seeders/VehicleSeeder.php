<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Branch;
use App\Models\Vehicle;
use Illuminate\Database\Seeder;

/**
 * Seeds 50 vehicles spread evenly over the branches: 29 recently listed, 6 listed long enough ago
 * to be flagged as stale, 5 reserved and 10 sold. Stock numbers run from VH-0001 to VH-0050.
 */
final class VehicleSeeder extends Seeder
{
    public function run(): void
    {
        $branchIds = Branch::query()->orderBy('id')->pluck('id')->all();

        $factories = [
            ...\array_fill(0, 29, Vehicle::factory()),
            ...\array_fill(0, 6, Vehicle::factory()->listedDaysAgo(Vehicle::STALE_AFTER_DAYS + 20)),
            ...\array_fill(0, 5, Vehicle::factory()->reserved()),
            ...\array_fill(0, 10, Vehicle::factory()->sold()),
        ];

        foreach ($factories as $index => $factory) {
            $factory->create([
                'branch_id' => $branchIds[($index % \count($branchIds))],
                'stock_number' => \sprintf('VH-%04d', ($index + 1)),
            ]);
        }
    }
}
