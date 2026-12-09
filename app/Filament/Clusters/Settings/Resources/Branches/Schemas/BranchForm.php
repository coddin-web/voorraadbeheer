<?php

declare(strict_types=1);

namespace App\Filament\Clusters\Settings\Resources\Branches\Schemas;

use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class BranchForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->label(__('Name'))
                    ->required()
                    ->maxLength(255)
                    ->unique(ignoreRecord: true),
                TextInput::make('city')
                    ->label(__('City'))
                    ->required()
                    ->maxLength(255),
                TextInput::make('code')
                    ->label(__('Code'))
                    ->required()
                    ->length(3)
                    ->unique(ignoreRecord: true)
                    ->dehydrateStateUsing(fn (string $state): string => \mb_strtoupper($state)),
            ]);
    }
}
