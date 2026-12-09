<?php

declare(strict_types=1);

namespace App\Filament\Resources\Vehicles\Tables;

use App\Enums\FuelType;
use App\Enums\VehicleStatus;
use App\Helpers\AuthHelper;
use App\Models\Vehicle;
use App\Services\Vehicles\MarkVehicleAsSold;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class VehiclesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('stock_number')
            ->columns([
                TextColumn::make('stock_number')
                    ->label(__('Stock number'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('make')
                    ->label(__('Vehicle'))
                    ->formatStateUsing(fn (Vehicle $record): string => $record->make . ' ' . $record->model)
                    ->searchable(['make', 'model']),
                TextColumn::make('build_year')
                    ->label(__('Build year'))
                    ->sortable(),
                TextColumn::make('mileage_km')
                    ->label(__('Mileage'))
                    ->numeric()
                    ->suffix(' km')
                    ->sortable(),
                TextColumn::make('fuel_type')
                    ->label(__('Fuel type'))
                    ->badge(),
                TextColumn::make('asking_price_cents')
                    ->label(__('Asking price'))
                    ->money('EUR', divideBy: 100)
                    ->sortable(),
                TextColumn::make('status')
                    ->label(__('Status'))
                    ->badge(),
                TextColumn::make('branch.name')
                    ->label(__('Branch'))
                    ->visible(fn (): bool => AuthHelper::user()->isAdmin()),
                TextColumn::make('listed_at')
                    ->label(__('Listed at'))
                    ->date()
                    ->sortable(),
                IconColumn::make('stale_since')
                    ->label(__('Stale'))
                    ->icon(fn (mixed $state): ?Heroicon => $state === null ? null : Heroicon::OutlinedClock)
                    ->color('warning')
                    ->tooltip(fn (Vehicle $record): ?string => $record->stale_since?->format('d-m-Y')),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label(__('Status'))
                    ->options(VehicleStatus::class),
                SelectFilter::make('fuel_type')
                    ->label(__('Fuel type'))
                    ->options(FuelType::class),
                SelectFilter::make('branch')
                    ->label(__('Branch'))
                    ->relationship('branch', 'name')
                    ->visible(fn (): bool => AuthHelper::user()->isAdmin()),
                TernaryFilter::make('stale')
                    ->label(__('Stale'))
                    ->nullable()
                    ->attribute('stale_since'),
            ])
            ->recordActions([
                EditAction::make(),
                Action::make('markAsSold')
                    ->label(__('Mark as sold'))
                    ->icon(Heroicon::OutlinedCheckCircle)
                    ->color('success')
                    ->requiresConfirmation()
                    ->authorize('markAsSold')
                    ->action(function (Vehicle $record, MarkVehicleAsSold $markVehicleAsSold): void {
                        $markVehicleAsSold->handle($record);

                        Notification::make()
                            ->title(__('Vehicle marked as sold'))
                            ->success()
                            ->send();
                    }),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
