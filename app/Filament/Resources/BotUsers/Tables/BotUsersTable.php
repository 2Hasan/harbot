<?php

declare(strict_types=1);

namespace App\Filament\Resources\BotUsers\Tables;

use App\Conversations\UserListing;
use App\Enums\UserStatus;
use App\Filament\Resources\Bots\BotResource;
use App\Models\Bot;
use App\Models\BotUser;
use App\Models\StartLink;
use App\Models\Tag;
use App\Telegram\Username;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Every user of every bot (§12, Users): one row per bot and user, with the bot, status, tags, and source. A row opens the user's page.
 */
class BotUsersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query
                ->with(['bot', 'telegramUser', 'sourceLink'])
                ->addSelect(['bot_user.*', 'tag_names' => UserListing::tagNamesQuery()]))
            ->columns([
                TextColumn::make('name')
                    ->label(__('users.panel.name'))
                    ->state(fn (BotUser $record): string => $record->telegramUser?->displayName() ?? '')
                    ->description(function (BotUser $record): ?string {
                        $username = $record->telegramUser?->username;

                        return Username::display($username);
                    })
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query
                        ->whereIn('bot_user.telegram_user_id', UserListing::matchingUsers($search))),

                TextColumn::make('bot.name')
                    ->label(__('users.list.bot')),

                TextColumn::make('status')
                    ->label(__('users.panel.status'))
                    ->formatStateUsing(fn (UserStatus $state): string => $state->label())
                    ->badge()
                    ->extraAttributes(['class' => 'hb-status'])
                    ->color(fn (UserStatus $state): string => match ($state) {
                        UserStatus::Active => 'success',
                        UserStatus::BlockedBot => 'gray',
                        UserStatus::Banned => 'danger',
                    }),

                TextColumn::make('tags')
                    ->label(__('users.panel.tags'))
                    ->state(fn (BotUser $record): array => UserListing::tagNames($record))
                    ->badge(),

                TextColumn::make('sourceLink.name')
                    ->label(__('users.list.source'))
                    ->placeholder('—'),

                TextColumn::make('message_count')
                    ->label(__('users.panel.messages'))
                    ->numeric()
                    ->sortable(),

                TextColumn::make('last_seen_at')
                    ->label(__('users.panel.last_seen'))
                    ->since()
                    ->placeholder(__('users.panel.never'))
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('bot_id')
                    ->label(__('users.list.filter_bot'))
                    ->options(fn (): array => Bot::query()->withTrashed()->orderBy('name')->pluck('name', 'id')->all()),

                SelectFilter::make('status')
                    ->label(__('users.panel.status'))
                    ->options(collect(UserStatus::cases())
                        ->mapWithKeys(fn (UserStatus $status): array => [$status->value => $status->label()])
                        ->all()),

                SelectFilter::make('tag')
                    ->label(__('users.panel.tag'))
                    ->options(fn (): array => Tag::query()
                        ->with(['bot' => fn ($bots) => $bots->withTrashed()])
                        ->orderBy('name')
                        ->get()
                        ->mapWithKeys(fn (Tag $tag): array => [$tag->id => self::labelOf($tag->name, $tag->bot)])
                        ->all())
                    ->query(fn (Builder $query, array $data): Builder => is_numeric($data['value'] ?? null)
                        ? UserListing::whereTagged($query, (int) $data['value'])
                        : $query),

                SelectFilter::make('source_link_id')
                    ->label(__('users.list.filter_source'))
                    ->options(fn (): array => StartLink::query()
                        ->with(['bot' => fn ($bots) => $bots->withTrashed()])
                        ->orderBy('name')
                        ->get()
                        ->mapWithKeys(fn (StartLink $link): array => [$link->id => self::labelOf($link->name, $link->bot)])
                        ->all()),
            ])
            ->recordUrl(fn (BotUser $record): string => BotResource::getUrl('user', ['record' => $record->bot, 'user' => $record]))
            ->defaultSort('last_seen_at', 'desc')
            ->emptyStateHeading(__('users.list.empty'));
    }

    /**
     * A filter option's label: the name, and the bot it belongs to, so the same name in two bots stays apart.
     */
    private static function labelOf(string $name, ?Bot $bot): string
    {
        return $name.' — '.($bot instanceof Bot ? $bot->name : '');
    }
}
