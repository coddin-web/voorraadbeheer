<?php

declare(strict_types=1);

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum AuctionPlatform: string implements HasLabel
{
    case Autorola = 'autorola';

    public function getLabel(): string
    {
        return match ($this) {
            self::Autorola => __('Autorola'),
        };
    }
}
