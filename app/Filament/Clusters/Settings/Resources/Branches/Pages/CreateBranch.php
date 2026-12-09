<?php

declare(strict_types=1);

namespace App\Filament\Clusters\Settings\Resources\Branches\Pages;

use App\Filament\Clusters\Settings\Resources\Branches\BranchResource;
use Filament\Resources\Pages\CreateRecord;

class CreateBranch extends CreateRecord
{
    protected static string $resource = BranchResource::class;
}
