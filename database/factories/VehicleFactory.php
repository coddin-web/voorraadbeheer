<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\FuelType;
use App\Enums\VehicleStatus;
use App\Models\Branch;
use App\Models\Vehicle;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Vehicle>
 */
final class VehicleFactory extends Factory
{
    /**
     * @var array<string, string>
     */
    private const array MODELS_BY_MAKE = [
        'Volkswagen' => 'Golf',
        'Toyota' => 'Yaris',
        'Kia' => 'Niro',
        'Peugeot' => '208',
        'Skoda' => 'Octavia',
        'Renault' => 'Clio',
        'Ford' => 'Focus',
        'Hyundai' => 'Kona',
        'Opel' => 'Corsa',
        'Volvo' => 'XC40',
        'Mazda' => 'CX-5',
        'Citroën' => 'C3',
    ];

    /**
     * @var list<string>
     */
    private const array COLOURS = [
        'Zwart',
        'Wit',
        'Grijs',
        'Zilver',
        'Blauw',
        'Rood',
    ];

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $makes = \array_keys(self::MODELS_BY_MAKE);
        $make = $makes[fake()->numberBetween(0, (\count($makes) - 1))];
        $purchasePriceCents = (fake()->numberBetween(4_000, 35_000) * 100);
        $askingPricePercentage = fake()->numberBetween(108, 120);

        return [
            'branch_id' => Branch::factory(),
            'stock_number' => fake()->unique()->numerify('VH-####'),
            'make' => $make,
            'model' => self::MODELS_BY_MAKE[$make],
            'build_year' => fake()->numberBetween(2012, 2025),
            'mileage_km' => fake()->numberBetween(5_000, 220_000),
            'fuel_type' => fake()->randomElement(FuelType::cases()),
            'colour' => fake()->randomElement(self::COLOURS),
            'purchase_price_cents' => $purchasePriceCents,
            'asking_price_cents' => \intdiv(($purchasePriceCents * $askingPricePercentage), 100),
            'status' => VehicleStatus::InStock,
            'listed_at' => now()->subDays(fake()->numberBetween(1, 80)),
            'sold_at' => null,
            'stale_since' => null,
        ];
    }

    public function sold(): self
    {
        return $this->state([
            'status' => VehicleStatus::Sold,
            'sold_at' => now()->subDays(fake()->numberBetween(1, 30)),
        ]);
    }

    public function reserved(): self
    {
        return $this->state([
            'status' => VehicleStatus::Reserved,
        ]);
    }

    public function stale(): self
    {
        return $this
            ->listedDaysAgo(Vehicle::STALE_AFTER_DAYS + 30)
            ->state([
                'stale_since' => now()->subDays(10),
            ]);
    }

    public function listedDaysAgo(int $days): self
    {
        return $this->state([
            'listed_at' => now()->subDays($days),
        ]);
    }
}
