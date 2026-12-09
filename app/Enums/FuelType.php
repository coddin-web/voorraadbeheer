<?php

declare(strict_types=1);

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum FuelType: string implements HasLabel
{
    case Petrol = 'petrol';
    case Diesel = 'diesel';
    case Electric = 'electric';
    case Hybrid = 'hybrid';

    public function getLabel(): string
    {
        return match ($this) {
            self::Petrol => __('Petrol'),
            self::Diesel => __('Diesel'),
            self::Electric => __('Electric'),
            self::Hybrid => __('Hybrid'),
        };
    }
}
