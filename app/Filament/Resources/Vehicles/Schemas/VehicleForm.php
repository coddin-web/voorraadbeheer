<?php

declare(strict_types=1);

namespace App\Filament\Resources\Vehicles\Schemas;

use App\Enums\FuelType;
use App\Enums\VehicleStatus;
use App\Helpers\AuthHelper;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class VehicleForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('Vehicle'))
                    ->columns(2)
                    ->schema([
                        TextInput::make('make')
                            ->label(__('Make'))
                            ->required()
                            ->maxLength(255),
                        TextInput::make('model')
                            ->label(__('Model'))
                            ->required()
                            ->maxLength(255),
                        TextInput::make('build_year')
                            ->label(__('Build year'))
                            ->required()
                            ->integer()
                            ->minValue(1950)
                            ->maxValue((int) now()->addYear()->format('Y')),
                        TextInput::make('mileage_km')
                            ->label(__('Mileage'))
                            ->required()
                            ->integer()
                            ->minValue(0)
                            ->suffix('km'),
                        Select::make('fuel_type')
                            ->label(__('Fuel type'))
                            ->options(FuelType::class)
                            ->required(),
                        TextInput::make('colour')
                            ->label(__('Colour'))
                            ->maxLength(255),
                    ]),
                Section::make(__('Stock'))
                    ->columns(2)
                    ->schema([
                        Select::make('branch_id')
                            ->label(__('Branch'))
                            ->relationship('branch', 'name')
                            ->visible(fn (): bool => AuthHelper::user()->isAdmin())
                            ->required(),
                        TextInput::make('stock_number')
                            ->label(__('Stock number'))
                            ->required()
                            ->regex('/^VH-\d{4}$/')
                            ->placeholder('VH-0001')
                            ->unique(ignoreRecord: true),
                        self::moneyInput('purchase_price_cents', __('Purchase price')),
                        self::moneyInput('asking_price_cents', __('Asking price')),
                        Select::make('status')
                            ->label(__('Status'))
                            ->options(VehicleStatus::class)
                            ->default(VehicleStatus::InStock)
                            ->required(),
                        DateTimePicker::make('listed_at')
                            ->label(__('Listed at'))
                            ->default(now())
                            ->required(),
                    ]),
            ]);
    }

    /**
     * Prices are stored in cents to avoid rounding errors, but entered in euros.
     */
    private static function moneyInput(string $name, string $label): TextInput
    {
        return TextInput::make($name)
            ->label($label)
            ->required()
            ->numeric()
            ->minValue(0)
            ->step(0.01)
            ->prefix('€')
            ->formatStateUsing(fn (mixed $state): ?float => \is_numeric($state) ? ((int) $state / 100) : null)
            ->dehydrateStateUsing(fn (mixed $state): int => \is_numeric($state) ? (int) \round(((float) $state * 100)) : 0);
    }
}
