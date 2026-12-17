<?php

declare(strict_types=1);

namespace App\Filament\Resources\BotUsers;

use App\Filament\Resources\BotUsers\Pages\ListBotUsers;
use App\Filament\Resources\BotUsers\Tables\BotUsersTable;
use App\Models\BotUser;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Every Telegram user across all bots (§12, Users). Read-only here: a user's chat, tags, and bans are handled on their own page.
 */
class BotUserResource extends Resource
{
    protected static ?int $navigationSort = 10;

    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?string $model = BotUser::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    public static function table(Table $table): Table
    {
        return BotUsersTable::configure($table);
    }

    public static function getNavigationGroup(): ?string
    {
        return __('navigation.manage');
    }

    public static function getNavigationLabel(): string
    {
        return __('users.list.navigation');
    }

    public static function getModelLabel(): string
    {
        return __('users.list.navigation');
    }

    public static function getPluralModelLabel(): string
    {
        return __('users.list.navigation');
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
            'index' => ListBotUsers::route('/'),
        ];
    }
}
