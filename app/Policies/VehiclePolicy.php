<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\UserRole;
use App\Enums\VehicleStatus;
use App\Models\User;
use App\Models\Vehicle;

/**
 * Admins may do everything. Managers run the stock of their own branch, salespeople can only
 * look at it and sell from it. A sold vehicle can never be sold again, not even by an admin.
 */
final class VehiclePolicy
{
    public function before(User $user, string $ability): ?bool
    {
        if ($user->isAdmin() && $ability !== 'markAsSold') {
            return true;
        }

        return null;
    }

    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Vehicle $vehicle): bool
    {
        return $this->worksAtBranchOf($user, $vehicle);
    }

    public function create(User $user): bool
    {
        return $user->role === UserRole::Manager;
    }

    public function update(User $user, Vehicle $vehicle): bool
    {
        return $user->role === UserRole::Manager && $this->worksAtBranchOf($user, $vehicle);
    }

    public function delete(User $user, Vehicle $vehicle): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }

    public function markAsSold(User $user, Vehicle $vehicle): bool
    {
        if ($vehicle->status === VehicleStatus::Sold) {
            return false;
        }

        return $user->isAdmin() || $this->worksAtBranchOf($user, $vehicle);
    }

    private function worksAtBranchOf(User $user, Vehicle $vehicle): bool
    {
        return $user->branch_id !== null && $user->branch_id === $vehicle->branch_id;
    }
}
