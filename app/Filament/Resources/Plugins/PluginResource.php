<?php

namespace App\Filament\Resources\Plugins;

use App\Filament\Resources\Plugins\Pages\ListPlugins;
use App\Filament\Resources\Plugins\Tables\PluginsTable;
use App\Models\Plugin;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

/**
 * The installed plugins, with the upload that installs or updates one, and the removal (§4).
 * The plugin page with its settings and the per-bot toggles arrive in phase 5.
 */
class PluginResource extends Resource
{
    protected static ?string $model = Plugin::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    public static function getNavigationLabel(): string
    {
        return __('plugins.panel.navigation');
    }

    public static function getModelLabel(): string
    {
        return __('plugins.panel.singular');
    }

    public static function getPluralModelLabel(): string
    {
        return __('plugins.panel.navigation');
    }

    public static function table(Table $table): Table
    {
        return PluginsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPlugins::route('/'),
        ];
    }

    public static function canCreate(): bool
    {
        return false;
    }
}
