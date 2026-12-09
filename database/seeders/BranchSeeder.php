<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Branch;
use Illuminate\Database\Seeder;

final class BranchSeeder extends Seeder
{
    public function run(): void
    {
        Branch::factory()
            ->forEachSequence(
                [
                    'name' => 'Vestiging Noord',
                    'city' => 'Assen',
                    'code' => 'NRD',
                ],
                [
                    'name' => 'Vestiging Midden',
                    'city' => 'Amersfoort',
                    'code' => 'MDN',
                ],
                [
                    'name' => 'Vestiging Zuid',
                    'city' => 'Eindhoven',
                    'code' => 'ZUD',
                ],
            )
            ->create();
    }
}
