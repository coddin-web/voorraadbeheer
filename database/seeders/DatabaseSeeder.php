<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;

final class DatabaseSeeder extends Seeder
{
    /**
     * The faker seed is fixed so every reset produces exactly the same demo data.
     */
    public const int FAKER_SEED = 20260101;

    public function run(): void
    {
        fake()->seed(self::FAKER_SEED);

        $this->call([
            BranchSeeder::class,
            UserSeeder::class,
            VehicleSeeder::class,
        ]);
    }
}
