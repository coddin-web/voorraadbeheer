<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\UserRole;
use App\Models\Branch;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
final class UserFactory extends Factory
{
    private static ?string $password = null;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->userName() . '@voorraadbeheer.test',
            'email_verified_at' => now(),
            'password' => self::$password ??= Hash::make('password'),
            'role' => UserRole::Salesperson,
            'branch_id' => Branch::factory(),
            'remember_token' => Str::random(10),
        ];
    }

    public function admin(): self
    {
        return $this->state([
            'role' => UserRole::Admin,
            'branch_id' => null,
        ]);
    }

    public function manager(): self
    {
        return $this->state([
            'role' => UserRole::Manager,
        ]);
    }

    public function salesperson(): self
    {
        return $this->state([
            'role' => UserRole::Salesperson,
        ]);
    }
}
