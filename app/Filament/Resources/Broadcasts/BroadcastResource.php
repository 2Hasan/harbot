<?php

declare(strict_types=1);

namespace App\Filament\Resources\Broadcasts;

use App\Filament\Resources\Broadcasts\Pages\CreateBroadcast;
use App\Filament\Resources\Broadcasts\Pages\ListBroadcasts;
use App\Filament\Resources\Broadcasts\Pages\ViewBroadcast;
use App\Filament\Resources\Broadcasts\Schemas\BroadcastInfolist;
use App\Filament\Resources\Broadcasts\Tables\BroadcastsTable;
use App\Models\Broadcast;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

/**
 * Broadcasts (§7): compose, preview, test, schedule or send, and follow the progress.
 */
class BroadcastResource extends Resource
{
    protected static ?int $navigationSort = 20;

    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?string $model = Broadcast::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMegaphone;

    public static function infolist(Schema $schema): Schema
    {
        return BroadcastInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return BroadcastsTable::configure($table);
    }

    public static function getNavigationGroup(): ?string
    {
        return __('navigation.manage');
    }

    public static function getNavigationLabel(): string
    {
        return __('broadcasts.navigation');
    }

    public static function getModelLabel(): string
    {
        return __('broadcasts.singular');
    }

    public static function getPluralModelLabel(): string
    {
        return __('broadcasts.navigation');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListBroadcasts::route('/'),
            'create' => CreateBroadcast::route('/create'),
            'view' => ViewBroadcast::route('/{record}'),
        ];
    }
}
