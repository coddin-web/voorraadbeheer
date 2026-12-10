<?php

declare(strict_types=1);

namespace App\Filament\Resources\Lots\Schemas;

use App\Models\Lot;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class LotInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('Lot'))
                    ->columns(2)
                    ->columnSpanFull()
                    ->schema([
                        TextEntry::make('title')
                            ->label(__('Title')),
                        TextEntry::make('subtitle')
                            ->label(__('Subtitle'))
                            ->placeholder('-'),
                        TextEntry::make('make')
                            ->label(__('Make'))
                            ->placeholder('-'),
                        TextEntry::make('model')
                            ->label(__('Model'))
                            ->placeholder('-'),
                        TextEntry::make('build_year')
                            ->label(__('Build year'))
                            ->placeholder('-'),
                        TextEntry::make('mileage_km')
                            ->label(__('Mileage'))
                            ->numeric()
                            ->suffix(' km')
                            ->placeholder('-'),
                        TextEntry::make('starting_price_cents')
                            ->label(__('Starting price'))
                            ->money('EUR', divideBy: 100)
                            ->placeholder('-'),
                        TextEntry::make('purchase_price_cents')
                            ->label(__('Purchase price'))
                            ->money('EUR', divideBy: 100)
                            ->placeholder('-'),
                        TextEntry::make('original_purchase_price_cents')
                            ->label(__('Original purchase price'))
                            ->money(fn (Lot $record): string => ($record->original_currency ?? 'EUR'), divideBy: 100)
                            ->placeholder('-'),
                        TextEntry::make('exchange_rate')
                            ->label(__('Exchange rate'))
                            ->numeric(maxDecimalPlaces: 8)
                            ->prefix('1 EUR = ')
                            ->suffix(fn (Lot $record): string => ' ' . $record->original_currency)
                            ->placeholder('-'),
                        TextEntry::make('exchange_rate_date')
                            ->label(__('Exchange rate date'))
                            ->date()
                            ->placeholder('-'),
                        TextEntry::make('closes_at')
                            ->label(__('Closes at'))
                            ->dateTime()
                            ->placeholder('-'),
                        TextEntry::make('synced_at')
                            ->label(__('Last synced at'))
                            ->dateTime()
                            ->placeholder('-'),
                        TextEntry::make('created_at')
                            ->label(__('Created at'))
                            ->dateTime(),
                    ]),
            ]);
    }
}
