<?php

declare(strict_types=1);

namespace App\Filament\Resources\Lots\Tables;

use App\Models\Lot;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class LotsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('title')
                    ->label(__('Title'))
                    ->description(fn (Lot $record): ?string => $record->subtitle)
                    ->wrap()
                    ->searchable(['title', 'subtitle']),
                TextColumn::make('make')
                    ->label(__('Make'))
                    ->searchable(),
                TextColumn::make('model')
                    ->label(__('Model'))
                    ->searchable(),
                TextColumn::make('build_year')
                    ->label(__('Build year'))
                    ->sortable(),
                TextColumn::make('mileage_km')
                    ->label(__('Mileage'))
                    ->numeric()
                    ->suffix(' km')
                    ->sortable(),
                TextColumn::make('starting_price_cents')
                    ->label(__('Starting price'))
                    ->money('EUR', divideBy: 100)
                    ->sortable(),
                TextColumn::make('purchase_price_cents')
                    ->label(__('Purchase price'))
                    ->money('EUR', divideBy: 100)
                    ->sortable(),
                TextColumn::make('closes_at')
                    ->label(__('Closes at'))
                    ->dateTime()
                    ->sortable(),
                TextColumn::make('synced_at')
                    ->label(__('Last synced at'))
                    ->dateTime()
                    ->placeholder('-')
                    ->sortable(),
                TextColumn::make('created_at')
                    ->label(__('Created at'))
                    ->dateTime()
                    ->sortable(),
            ])
            ->recordActions([
                ViewAction::make(),
            ])
            ->emptyStateHeading(__('No lots yet'))
            ->emptyStateDescription(__('No lots have been saved yet.'));
    }
}
