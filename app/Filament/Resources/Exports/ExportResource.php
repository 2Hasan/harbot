<?php

declare(strict_types=1);

namespace App\Filament\Resources\Exports;

use App\Filament\Resources\Exports\Pages\ListExports;
use App\Filament\Resources\Exports\Tables\ExportsTable;
use App\Models\Export;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Data exports (§9): the list of exports, their state, and a download for each one that is ready. A new export is requested from the list.
 */
class ExportResource extends Resource
{
    protected static ?int $navigationSort = 40;

    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?string $model = Export::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowDownTray;

    public static function table(Table $table): Table
    {
        return ExportsTable::configure($table);
    }

    public static function getNavigationGroup(): ?string
    {
        return __('navigation.manage');
    }

    public static function getNavigationLabel(): string
    {
        return __('growth.exports.navigation');
    }

    public static function getModelLabel(): string
    {
        return __('growth.exports.navigation');
    }

    public static function getPluralModelLabel(): string
    {
        return __('growth.exports.navigation');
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
            'index' => ListExports::route('/'),
        ];
    }
}
