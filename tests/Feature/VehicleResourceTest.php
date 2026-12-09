<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\FuelType;
use App\Enums\VehicleStatus;
use App\Filament\Resources\Vehicles\Pages\CreateVehicle;
use App\Filament\Resources\Vehicles\Pages\EditVehicle;
use App\Filament\Resources\Vehicles\Pages\ListVehicles;
use App\Filament\Resources\Vehicles\Schemas\VehicleForm;
use App\Filament\Resources\Vehicles\Tables\VehiclesTable;
use App\Filament\Resources\Vehicles\VehicleResource;
use App\Models\Branch;
use App\Models\User;
use App\Models\Vehicle;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\TestCase;

#[CoversClass(VehicleResource::class)]
#[CoversClass(VehiclesTable::class)]
#[CoversClass(VehicleForm::class)]
#[CoversClass(ListVehicles::class)]
#[CoversClass(CreateVehicle::class)]
#[CoversClass(EditVehicle::class)]
final class VehicleResourceTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_manager_only_sees_the_vehicles_of_their_own_branch(): void
    {
        $manager = User::factory()->manager()->create();
        $ownVehicles = Vehicle::factory()->count(2)->for($manager->branch ?? Branch::factory()->create())->create();
        $otherVehicles = Vehicle::factory()->count(2)->create();

        $this->actingAs($manager);

        Livewire::test(ListVehicles::class)
            ->assertCanSeeTableRecords($ownVehicles)
            ->assertCanNotSeeTableRecords($otherVehicles);
    }

    public function test_an_admin_sees_the_vehicles_of_every_branch(): void
    {
        $vehicles = Vehicle::factory()->count(3)->create();

        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(ListVehicles::class)
            ->assertCanSeeTableRecords($vehicles);
    }

    public function test_vehicles_can_be_searched_by_stock_number(): void
    {
        $match = Vehicle::factory()->create(['stock_number' => 'VH-1234']);
        $other = Vehicle::factory()->create(['stock_number' => 'VH-5678']);

        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(ListVehicles::class)
            ->searchTable('VH-1234')
            ->assertCanSeeTableRecords([$match])
            ->assertCanNotSeeTableRecords([$other]);
    }

    public function test_a_salesperson_cannot_open_the_edit_page(): void
    {
        $salesperson = User::factory()->salesperson()->create();
        $vehicle = Vehicle::factory()->create(['branch_id' => $salesperson->branch_id]);

        $this->actingAs($salesperson)
            ->get(EditVehicle::getUrl(['record' => $vehicle]))
            ->assertForbidden();
    }

    public function test_a_vehicle_can_be_marked_as_sold_from_the_table(): void
    {
        $salesperson = User::factory()->salesperson()->create();
        $vehicle = Vehicle::factory()->create(['branch_id' => $salesperson->branch_id]);

        $this->actingAs($salesperson);

        Livewire::test(ListVehicles::class)
            ->callAction(TestAction::make('markAsSold')->table($vehicle))
            ->assertNotified();

        self::assertSame(VehicleStatus::Sold, $vehicle->refresh()->status);
    }

    public function test_the_mark_as_sold_action_is_hidden_on_sold_vehicles(): void
    {
        $vehicle = Vehicle::factory()->sold()->create();

        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(ListVehicles::class)
            ->assertActionHidden(TestAction::make('markAsSold')->table($vehicle));
    }

    public function test_a_manager_creates_a_vehicle_in_their_own_branch(): void
    {
        $manager = User::factory()->manager()->create();

        $this->actingAs($manager);

        Livewire::test(CreateVehicle::class)
            ->fillForm([
                'make' => 'Volkswagen',
                'model' => 'Golf',
                'build_year' => 2020,
                'mileage_km' => 45000,
                'fuel_type' => FuelType::Petrol,
                'stock_number' => 'VH-0999',
                'purchase_price_cents' => '15000',
                'asking_price_cents' => '17250.50',
                'status' => VehicleStatus::InStock,
                'listed_at' => now(),
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $vehicle = Vehicle::query()->where('stock_number', 'VH-0999')->firstOrFail();
        self::assertSame($manager->branch_id, $vehicle->branch_id);
        self::assertSame(1_500_000, $vehicle->purchase_price_cents);
        self::assertSame(1_725_050, $vehicle->asking_price_cents);
    }

    public function test_a_manager_can_update_a_vehicle_of_their_branch(): void
    {
        $manager = User::factory()->manager()->create();
        $vehicle = Vehicle::factory()->create([
            'branch_id' => $manager->branch_id,
            'asking_price_cents' => 1_000_000,
        ]);

        $this->actingAs($manager);

        Livewire::test(EditVehicle::class, ['record' => $vehicle->getRouteKey()])
            ->assertSchemaStateSet(['asking_price_cents' => 10000])
            ->fillForm(['asking_price_cents' => '9500'])
            ->call('save')
            ->assertHasNoFormErrors();

        self::assertSame(950_000, $vehicle->refresh()->asking_price_cents);
    }
}
