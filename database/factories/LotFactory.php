<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Lot;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Lot>
 */
final class LotFactory extends Factory
{
    /**
     * @var array<string, string>
     */
    private const array MODELS_BY_MAKE = [
        'Volkswagen' => 'Polo',
        'Toyota' => 'Corolla',
        'Kia' => 'Ceed',
        'Peugeot' => '308',
        'Skoda' => 'Fabia',
    ];

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $makes = \array_keys(self::MODELS_BY_MAKE);
        $make = $makes[fake()->numberBetween(0, (\count($makes) - 1))];
        $model = self::MODELS_BY_MAKE[$make];
        $buildYear = fake()->numberBetween(2014, 2024);

        return [
            'title' => \sprintf('%s %s', $make, $model),
            'subtitle' => fake()->randomElement(['1.5 TSI, Petrol, Auto', '2.0 TDI, Diesel, Manual', 'Electric, Auto']),
            'make' => $make,
            'model' => $model,
            'build_year' => $buildYear,
            'mileage_km' => fake()->numberBetween(10_000, 200_000),
            'starting_price_cents' => (fake()->numberBetween(2_000, 25_000) * 100),
            'purchase_price_cents' => null,
            'closes_at' => now()->addDays(fake()->numberBetween(1, 14)),
        ];
    }
}
