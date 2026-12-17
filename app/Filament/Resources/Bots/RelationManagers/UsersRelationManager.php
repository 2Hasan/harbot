<?php

declare(strict_types=1);

namespace App\Filament\Resources\Bots\RelationManagers;

use App\Conversations\UserListing;
use App\Enums\UserStatus;
use App\Filament\Resources\Bots\BotResource;
use App\Models\Bot;
use App\Models\BotUser;
use App\Models\Tag;
use App\Telegram\Username;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * The bot's users (§5, §12): everyone the bot has seen, with status, tags, and activity. A row opens the user's page.
 */
class UsersRelationManager extends RelationManager
{
    protected static string $relationship = 'botUsers';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('users.panel.tab');
    }

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query
                ->with('telegramUser')
                ->addSelect(['bot_user.*', 'tag_names' => UserListing::tagNamesQuery()]))
            ->columns([
                TextColumn::make('name')
                    ->label(__('users.panel.name'))
                    ->state(fn (BotUser $record): string => $record->telegramUser?->displayName() ?? '')
                    ->description(fn (BotUser $record): ?string => $this->usernameOf($record))
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query
                        ->whereIn('bot_user.telegram_user_id', UserListing::matchingUsers($search))),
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
                TextColumn::make('rate_limited_count')
                    ->label(__('operations.panel.limit_hits'))
                    ->numeric()
                    ->color(fn (BotUser $record): ?string => $record->rate_limited_count >= config()->integer('platform.flood.repeat_threshold', 3) ? 'danger' : null)
                    ->sortable(),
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
                SelectFilter::make('status')
                    ->label(__('users.panel.status'))
                    ->options(collect(UserStatus::cases())
                        ->mapWithKeys(fn (UserStatus $status): array => [$status->value => $status->label()])
                        ->all()),
                SelectFilter::make('tag')
                    ->label(__('users.panel.tag'))
                    ->options(fn (): array => Tag::query()
                        ->where('bot_id', $this->bot()->id)
                        ->orderBy('name')
                        ->pluck('name', 'id')
                        ->all())
                    ->query(fn (Builder $query, array $data): Builder => is_numeric($data['value'] ?? null)
                        ? UserListing::whereTagged($query, (int) $data['value'])
                        : $query),
            ])
            ->recordUrl(fn (BotUser $record): string => BotResource::getUrl('user', [
                'record' => $this->bot(),
                'user' => $record,
            ]))
            ->defaultSort('last_seen_at', 'desc');
    }

    private function bot(): Bot
    {
        $owner = $this->getOwnerRecord();

        assert($owner instanceof Bot);

        return $owner;
    }

    private function usernameOf(BotUser $record): ?string
    {
        $username = $record->telegramUser?->username;

        return Username::display($username);
    }
}
