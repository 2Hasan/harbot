<?php

declare(strict_types=1);

namespace App\Filament\Resources\Bots;

use App\Filament\Resources\Bots\Pages\BotSimulator;
use App\Filament\Resources\Bots\Pages\CreateBot;
use App\Filament\Resources\Bots\Pages\EditBot;
use App\Filament\Resources\Bots\Pages\ListBots;
use App\Filament\Resources\Bots\Pages\ViewBot;
use App\Filament\Resources\Bots\Pages\ViewBotUser;
use App\Filament\Resources\Bots\RelationManagers\PluginsRelationManager;
use App\Filament\Resources\Bots\RelationManagers\StartLinksRelationManager;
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
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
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

    /**
     * A bot is found by its name or its username, and its username is shown beside it (§9).
     *
     * @return array<string>
     */
    public static function getGloballySearchableAttributes(): array
    {
        return ['name', 'username'];
    }

    /**
     * The bot's mark beside its name in the global search (§12).
     */
    public static function getGlobalSearchResultTitle(Model $record): string|Htmlable
    {
        return $record instanceof Bot
            ? view('filament.search.bot-result', ['bot' => $record])
            : '';
    }

    /**
     * @return array<string, string>
     */
    public static function getGlobalSearchResultDetails(Model $record): array
    {
        return $record instanceof Bot && $record->username !== null ? [__('search.details.username') => '@'.$record->username] : [];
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
            StartLinksRelationManager::class,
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
            'simulator' => BotSimulator::route('/{record}/simulator'),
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
