<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Branch;
use App\Models\User;
use Illuminate\Database\Seeder;

final class UserSeeder extends Seeder
{
    public function run(): void
    {
        $branch = Branch::query()->where('code', 'MDN')->firstOrFail();

        User::factory()->admin()->create([
            'name' => 'Beheerder Demo',
            'email' => 'admin@voorraadbeheer.test',
        ]);

        User::factory()->manager()->for($branch)->create([
            'name' => 'Manager Demo',
            'email' => 'manager@voorraadbeheer.test',
        ]);

        User::factory()->salesperson()->for($branch)->create([
            'name' => 'Verkoper Demo',
            'email' => 'verkoper@voorraadbeheer.test',
        ]);
    }
}
