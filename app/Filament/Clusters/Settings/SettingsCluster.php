<?php

declare(strict_types=1);

namespace App\Filament\Clusters\Settings;

use App\Helpers\AuthHelper;
use BackedEnum;
use Filament\Clusters\Cluster;
use Filament\Pages\Enums\SubNavigationPosition;
use Filament\Support\Icons\Heroicon;

/**
 * Settings change how the whole application behaves, so only admins can open them.
 */
class SettingsCluster extends Cluster
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    protected static ?int $navigationSort = 9999;

    protected static ?SubNavigationPosition $subNavigationPosition = SubNavigationPosition::Top;

    public static function getNavigationLabel(): string
    {
        return __('Settings');
    }

    public static function getClusterBreadcrumb(): string
    {
        return __('Settings');
    }

    public static function canAccess(): bool
    {
        return AuthHelper::user()->isAdmin();
    }
}
