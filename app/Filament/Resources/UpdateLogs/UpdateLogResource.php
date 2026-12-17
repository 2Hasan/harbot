<?php

declare(strict_types=1);

namespace App\Filament\Resources\UpdateLogs;

use App\Filament\Resources\UpdateLogs\Pages\ListUpdateLogs;
use App\Filament\Resources\UpdateLogs\Pages\ViewUpdateLog;
use App\Filament\Resources\UpdateLogs\Schemas\UpdateLogInfolist;
use App\Filament\Resources\UpdateLogs\Tables\UpdateLogsTable;
use App\Models\UpdateLog;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * The update log (§8). Read-only: an entry is written by the bot, and pruned by the scheduler, never edited from the panel.
 */
class UpdateLogResource extends Resource
{
    protected static ?int $navigationSort = 20;

    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?string $model = UpdateLog::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    public static function infolist(Schema $schema): Schema
    {
        return UpdateLogInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return UpdateLogsTable::configure($table);
    }

    public static function getNavigationGroup(): ?string
    {
        return __('navigation.monitor');
    }

    public static function getNavigationLabel(): string
    {
        return __('insight.update_log.navigation');
    }

    public static function getModelLabel(): string
    {
        return __('insight.update_log.navigation');
    }

    public static function getPluralModelLabel(): string
    {
        return __('insight.update_log.navigation');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListUpdateLogs::route('/'),
            'view' => ViewUpdateLog::route('/{record}'),
        ];
    }
}
