<?php

declare(strict_types=1);

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum VehicleStatus: string implements HasColor, HasLabel
{
    case InStock = 'in_stock';
    case Reserved = 'reserved';
    case Sold = 'sold';

    public function getLabel(): string
    {
        return match ($this) {
            self::InStock => __('In stock'),
            self::Reserved => __('Reserved'),
            self::Sold => __('Sold'),
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::InStock => 'success',
            self::Reserved => 'warning',
            self::Sold => 'gray',
        };
    }
}
