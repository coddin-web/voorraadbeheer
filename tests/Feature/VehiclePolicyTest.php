<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\User;
use App\Models\Vehicle;
use App\Policies\VehiclePolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

#[CoversClass(VehiclePolicy::class)]
final class VehiclePolicyTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return iterable<string, array{0: string, 1: string, 2: string, 3: bool}>
     */
    public static function abilityProvider(): iterable
    {
        $expectations = [
            'viewAny' => [
                'admin' => true,
                'manager' => true,
                'salesperson' => true,
            ],
            'view' => [
                'admin' => true,
                'manager' => true,
                'salesperson' => true,
            ],
            'create' => [
                'admin' => true,
                'manager' => true,
                'salesperson' => false,
            ],
            'update' => [
                'admin' => true,
                'manager' => true,
                'salesperson' => false,
            ],
            'delete' => [
                'admin' => true,
                'manager' => false,
                'salesperson' => false,
            ],
            'markAsSold' => [
                'admin' => true,
                'manager' => true,
                'salesperson' => true,
            ],
        ];

        foreach ($expectations as $ability => $roles) {
            foreach ($roles as $role => $allowed) {
                yield \sprintf('%s may %s own branch vehicle', $role, $ability) => [$role, $ability, 'own', $allowed];

                $allowedOnOtherBranch = $role === 'admin' || \in_array($ability, ['viewAny', 'create'], true) ? $allowed : false;

                yield \sprintf('%s may %s other branch vehicle', $role, $ability) => [$role, $ability, 'other', $allowedOnOtherBranch];
            }
        }
    }

    #[DataProvider('abilityProvider')]
    public function test_the_policy_matrix(string $role, string $ability, string $branch, bool $expected): void
    {
        $ownBranch = Branch::factory()->create();
        $user = $this->userWithRole($role, $ownBranch);
        $vehicle = Vehicle::factory()
            ->for($branch === 'own' ? $ownBranch : Branch::factory()->create())
            ->create();

        $arguments = \in_array($ability, ['viewAny', 'create'], true) ? Vehicle::class : $vehicle;

        self::assertSame($expected, Gate::forUser($user)->allows($ability, $arguments));
    }

    /**
     * @return iterable<string, array{0: string}>
     */
    public static function roleProvider(): iterable
    {
        yield 'admin' => ['admin'];
        yield 'manager' => ['manager'];
        yield 'salesperson' => ['salesperson'];
    }

    #[DataProvider('roleProvider')]
    public function test_nobody_can_sell_a_sold_vehicle(string $role): void
    {
        $branch = Branch::factory()->create();
        $user = $this->userWithRole($role, $branch);
        $vehicle = Vehicle::factory()->for($branch)->sold()->create();

        self::assertFalse(Gate::forUser($user)->allows('markAsSold', $vehicle));
    }

    public function test_a_user_without_a_branch_sees_no_branch_vehicles(): void
    {
        $user = User::factory()->manager()->create(['branch_id' => null]);
        $vehicle = Vehicle::factory()->create();

        self::assertFalse(Gate::forUser($user)->allows('view', $vehicle));
    }

    private function userWithRole(string $role, Branch $branch): User
    {
        return match ($role) {
            'admin' => User::factory()->admin()->create(),
            'manager' => User::factory()->manager()->for($branch)->create(),
            default => User::factory()->salesperson()->for($branch)->create(),
        };
    }
}
