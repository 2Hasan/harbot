<?php

namespace App\Filament\Resources\Bots;

use App\Filament\Resources\Bots\Pages\CreateBot;
use App\Filament\Resources\Bots\Pages\EditBot;
use App\Filament\Resources\Bots\Pages\ListBots;
use App\Filament\Resources\Bots\Pages\ViewBot;
use App\Filament\Resources\Bots\Pages\ViewBotUser;
use App\Filament\Resources\Bots\RelationManagers\PluginsRelationManager;
use App\Filament\Resources\Bots\RelationManagers\UsersRelationManager;
use App\Filament\Resources\Bots\Schemas\BotForm;
use App\Filament\Resources\Bots\Schemas\BotInfolist;
use App\Filament\Resources\Bots\Tables\BotsTable;
use App\Models\Bot;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;

class BotResource extends Resource
{
    protected static ?string $model = Bot::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    public static function form(Schema $schema): Schema
    {
        return BotForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return BotInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return BotsTable::configure($table);
    }

    public static function getNavigationLabel(): string
    {
        return __('bots.navigation');
    }

    public static function getModelLabel(): string
    {
        return __('bots.singular');
    }

    public static function getPluralModelLabel(): string
    {
        return __('bots.navigation');
    }

    public static function getRelations(): array
    {
        return [
            UsersRelationManager::class,
            PluginsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListBots::route('/'),
            'create' => CreateBot::route('/create'),
            'view' => ViewBot::route('/{record}'),
            'edit' => EditBot::route('/{record}/edit'),
            'user' => ViewBotUser::route('/{record}/users/{user}'),
        ];
    }

    public static function getRecordRouteBindingEloquentQuery(): Builder
    {
        return parent::getRecordRouteBindingEloquentQuery()
            ->withoutGlobalScopes([
                SoftDeletingScope::class,
            ]);
    }
}
