<?php

declare(strict_types=1);

namespace App\Filament\Resources\Vehicles\Pages;

use App\Filament\Resources\Vehicles\VehicleResource;
use App\Helpers\AuthHelper;
use Filament\Resources\Pages\CreateRecord;

class CreateVehicle extends CreateRecord
{
    protected static string $resource = VehicleResource::class;

    /**
     * Only admins pick a branch; everyone else adds vehicles to the branch they work at.
     *
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $user = AuthHelper::user();

        if (!$user->isAdmin()) {
            $data['branch_id'] = $user->branch_id;
        }

        return $data;
    }
}
