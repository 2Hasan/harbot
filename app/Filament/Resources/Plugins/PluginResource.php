<?php

declare(strict_types=1);

namespace App\Filament\Resources\Plugins;

use App\Filament\Resources\Plugins\Pages\ListPlugins;
use App\Filament\Resources\Plugins\Pages\ViewPlugin;
use App\Filament\Resources\Plugins\RelationManagers\BotsRelationManager;
use App\Filament\Resources\Plugins\Schemas\PluginInfolist;
use App\Filament\Resources\Plugins\Tables\PluginsTable;
use App\Models\Plugin;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * The installed plugins, with the upload that installs or updates one, and the removal (§4).
 * The plugin page with its settings and the per-bot toggles arrive in phase 5.
 */
class PluginResource extends Resource
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPuzzlePiece;

    protected static ?int $navigationSort = 30;

    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?string $model = Plugin::class;

    /**
     * A plugin is found by its name or its slug (§9).
     *
     * @return array<string>
     */
    public static function getGloballySearchableAttributes(): array
    {
        return ['name', 'slug'];
    }

    public static function getGlobalSearchResultTitle(Model $record): string
    {
        return $record instanceof Plugin ? $record->name : '';
    }

    public static function getNavigationGroup(): ?string
    {
        return __('navigation.manage');
    }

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

    public static function infolist(Schema $schema): Schema
    {
        return PluginInfolist::configure($schema);
    }

    public static function getRelations(): array
    {
        return [
            BotsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPlugins::route('/'),
            'view' => ViewPlugin::route('/{record}'),
        ];
    }

    public static function canCreate(): bool
    {
        return false;
    }
}
