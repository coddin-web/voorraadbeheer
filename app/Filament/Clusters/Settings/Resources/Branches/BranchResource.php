<?php

declare(strict_types=1);

namespace App\Filament\Clusters\Settings\Resources\Branches;

use App\Filament\Clusters\Settings\Resources\Branches\Pages\CreateBranch;
use App\Filament\Clusters\Settings\Resources\Branches\Pages\EditBranch;
use App\Filament\Clusters\Settings\Resources\Branches\Pages\ListBranches;
use App\Filament\Clusters\Settings\Resources\Branches\Schemas\BranchForm;
use App\Filament\Clusters\Settings\Resources\Branches\Tables\BranchesTable;
use App\Filament\Clusters\Settings\SettingsCluster;
use App\Models\Branch;
use BackedEnum;
use Filament\Resources\Pages\PageRegistration;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

/**
 * @extends resource<Branch>
 */
class BranchResource extends Resource
{
    protected static ?string $model = Branch::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingStorefront;

    protected static ?string $cluster = SettingsCluster::class;

    protected static ?string $recordTitleAttribute = 'name';

    public static function getModelLabel(): string
    {
        return __('Branch');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Branches');
    }

    /**
     * Filament does not apply a cluster's access check to the resources inside it, so the
     * resource asks the cluster itself.
     */
    public static function canAccess(): bool
    {
        return SettingsCluster::canAccess() && parent::canAccess();
    }

    public static function form(Schema $schema): Schema
    {
        return BranchForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return BranchesTable::configure($table);
    }

    /**
     * @return array<string, PageRegistration>
     */
    public static function getPages(): array
    {
        return [
            'index' => ListBranches::route('/'),
            'create' => CreateBranch::route('/create'),
            'edit' => EditBranch::route('/{record}/edit'),
        ];
    }
}
