<?php

declare(strict_types=1);

namespace App\Filament\Resources\Bots;

use App\Enums\BotStatus;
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
use App\Telegram\Username;
use BackedEnum;
use Filament\Navigation\NavigationItem;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\HtmlString;

class BotResource extends Resource
{
    protected static ?string $model = Bot::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSquares2x2;

    protected static ?string $recordTitleAttribute = 'name';

    protected static bool $hasTitleCaseModelLabel = false;

    /** The navigation lists this many bots. The rest are one click away, on the list of all bots. */
    private const NAVIGATION_LIMIT = 8;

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
        return $record instanceof Bot && $record->username !== null ? [__('search.details.username') => (string) Username::display($record->username)] : [];
    }

    public static function getNavigationLabel(): string
    {
        return __('bots.all');
    }

    /**
     * The bots are the main subject of the panel, so each one is in the navigation with its mark and its state (§12, Layout).
     *
     * @return array<NavigationItem>
     */
    public static function getNavigationItems(): array
    {
        $items = [];

        foreach (Bot::query()->orderBy('name')->limit(self::NAVIGATION_LIMIT)->get() as $index => $bot) {
            [$state, $color] = match (true) {
                $bot->status === BotStatus::Active && $bot->hasRecentError() => [__('bots.status.error'), 'danger'],
                $bot->in_maintenance => [__('bots.status.maintenance'), 'warning'],
                $bot->status === BotStatus::Active => [$bot->status->label(), 'success'],
                default => [$bot->status->label(), 'gray'],
            };

            $items[] = NavigationItem::make($bot->name)
                ->group(__('bots.navigation'))
                ->icon(new HtmlString('<img src="'.e($bot->photoUrl()).'" alt="" class="hb-nav-mark">'))
                ->badge($state, $color)
                ->url(static::getUrl('view', ['record' => $bot]))
                ->isActiveWhen(fn (): bool => self::isOpen($bot))
                ->sort($index);
        }

        $items[] = NavigationItem::make(static::getNavigationLabel())
            ->group(__('bots.navigation'))
            ->icon(Heroicon::OutlinedSquares2x2)
            ->url(static::getUrl('index'))
            ->isActiveWhen(fn (): bool => request()->routeIs(static::getRouteBaseName().'.index', static::getRouteBaseName().'.create'))
            ->sort(self::NAVIGATION_LIMIT);

        return $items;
    }

    /**
     * True on every page of this bot: its own page, its users, its simulator, and its settings.
     */
    private static function isOpen(Bot $bot): bool
    {
        $record = request()->route('record');

        return request()->routeIs(static::getRouteBaseName().'.*') && is_scalar($record) && (int) $record === $bot->id;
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
