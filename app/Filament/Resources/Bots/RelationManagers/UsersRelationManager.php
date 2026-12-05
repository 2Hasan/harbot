<?php

namespace App\Filament\Resources\Bots\RelationManagers;

use App\Enums\UserStatus;
use App\Filament\Resources\Bots\BotResource;
use App\Models\Bot;
use App\Models\BotUser;
use App\Models\Tag;
use App\Models\TelegramUser;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * The bot's users (§5, §12): everyone the bot has seen, with status, tags, and activity. A row opens the user's page.
 */
class UsersRelationManager extends RelationManager
{
    protected static string $relationship = 'botUsers';

    /** The database joins a user's tag names with this, and the table splits them again. */
    private const TAG_SEPARATOR = '||';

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
                ->addSelect(['bot_user.*', 'tag_names' => $this->tagNamesQuery()]))
            ->columns([
                TextColumn::make('name')
                    ->label(__('users.panel.name'))
                    ->state(fn (BotUser $record): string => $record->telegramUser?->displayName() ?? '')
                    ->description(fn (BotUser $record): ?string => $this->usernameOf($record))
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query
                        ->whereIn('bot_user.telegram_user_id', $this->matchingUsers($search))),
                TextColumn::make('status')
                    ->label(__('users.panel.status'))
                    ->formatStateUsing(fn (UserStatus $state): string => $state->label())
                    ->badge()
                    ->color(fn (UserStatus $state): string => match ($state) {
                        UserStatus::Active => 'success',
                        UserStatus::BlockedBot => 'gray',
                        UserStatus::Banned => 'danger',
                    }),
                TextColumn::make('tags')
                    ->label(__('users.panel.tags'))
                    ->state(fn (BotUser $record): array => $this->tagNames($record))
                    ->badge(),
                TextColumn::make('rate_limited_count')
                    ->label(__('operations.panel.limit_hits'))
                    ->numeric()
                    ->badge()
                    ->color(fn (BotUser $record): string => $record->rate_limited_count >= config()->integer('platform.flood.repeat_threshold', 3) ? 'danger' : 'gray')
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
                    ->query(fn (Builder $query, array $data): Builder => filled($data['value'] ?? null)
                        ? $query->whereIn('bot_user.telegram_user_id', DB::table('bot_user_tag')
                            ->select('telegram_user_id')
                            ->where('bot_id', $this->bot()->id)
                            ->where('tag_id', $data['value']))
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

        return $username !== null ? '@'.$username : null;
    }

    /**
     * The tag names of every user, as one subquery, so the table costs one query and not one per row.
     */
    private function tagNamesQuery(): \Illuminate\Database\Query\Builder
    {
        return DB::table('bot_user_tag')
            ->join('tags', 'tags.id', '=', 'bot_user_tag.tag_id')
            ->selectRaw('string_agg(tags.name, ? ORDER BY tags.name)', [self::TAG_SEPARATOR])
            ->whereColumn('bot_user_tag.bot_id', 'bot_user.bot_id')
            ->whereColumn('bot_user_tag.telegram_user_id', 'bot_user.telegram_user_id');
    }

    /**
     * @return list<string>
     */
    private function tagNames(BotUser $record): array
    {
        $names = $record->getAttribute('tag_names');

        return is_string($names) && $names !== '' ? explode(self::TAG_SEPARATOR, $names) : [];
    }

    /**
     * The telegram user ids whose name or username contains the search text, with LIKE characters escaped.
     *
     * @return Builder<TelegramUser>
     */
    private function matchingUsers(string $search): Builder
    {
        $pattern = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search).'%';

        return TelegramUser::query()
            ->select('id')
            ->where(function (Builder $query) use ($pattern): void {
                $query->where('first_name', 'ilike', $pattern)
                    ->orWhere('last_name', 'ilike', $pattern)
                    ->orWhere('username', 'ilike', $pattern);
            });
    }
}
