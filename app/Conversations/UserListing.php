<?php

declare(strict_types=1);

namespace App\Conversations;

use App\Models\BotUser;
use App\Models\TelegramUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

/**
 * The parts of the users lists that the bot's own tab and the global Users page share (§5, §12): the tag names of a user,
 * the tag filter, and the search across names and usernames. Every query here expects the table alias "bot_user".
 */
final class UserListing
{
    /** The database joins a user's tag names with this, and the list splits them again. */
    public const TAG_SEPARATOR = '||';

    /**
     * The tag names of every user, as one subquery, so a list costs one query and not one per row.
     */
    public static function tagNamesQuery(): QueryBuilder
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
    public static function tagNames(BotUser $record): array
    {
        $names = $record->getAttribute('tag_names');

        return is_string($names) && $names !== '' ? explode(self::TAG_SEPARATOR, $names) : [];
    }

    /**
     * Keeps the users that carry the tag. A tag belongs to one bot, so the bot is matched too.
     *
     * @param  Builder<BotUser>  $query
     * @return Builder<BotUser>
     */
    public static function whereTagged(Builder $query, int $tagId): Builder
    {
        return $query->whereExists(DB::table('bot_user_tag')
            ->selectRaw('1')
            ->whereColumn('bot_user_tag.bot_id', 'bot_user.bot_id')
            ->whereColumn('bot_user_tag.telegram_user_id', 'bot_user.telegram_user_id')
            ->where('bot_user_tag.tag_id', $tagId));
    }

    /**
     * The telegram user ids whose name or username contains the search text, with LIKE characters escaped.
     *
     * @return Builder<TelegramUser>
     */
    public static function matchingUsers(string $search): Builder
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
