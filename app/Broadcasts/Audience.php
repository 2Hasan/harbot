<?php

declare(strict_types=1);

namespace App\Broadcasts;

use App\Enums\RecipientStatus;
use App\Enums\UserStatus;
use App\Models\Bot;
use App\Models\BotUser;
use App\Models\Broadcast;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

/**
 * Who a broadcast can reach (§7): active users who have a private chat with the bot, narrowed by the filters.
 *
 * The recipients are copied when sending starts (freeze), so a later change to the audience never changes a running broadcast.
 */
final class Audience
{
    /**
     * @return Builder<BotUser>
     */
    public function query(Bot $bot, AudienceFilters $filters): Builder
    {
        return BotUser::query()
            ->join('telegram_users', 'telegram_users.id', '=', 'bot_user.telegram_user_id')
            ->where('bot_user.bot_id', $bot->id)
            ->where('bot_user.status', UserStatus::Active->value)
            ->whereExists(fn (QueryBuilder $chats): QueryBuilder => $chats->selectRaw('1')
                ->from('chats')
                ->whereColumn('chats.bot_id', 'bot_user.bot_id')
                ->whereColumn('chats.telegram_chat_id', 'telegram_users.telegram_id')
                ->where('chats.type', 'private'))
            ->when($filters->lastSeenDays !== null, fn (Builder $query): Builder => $query
                ->where('bot_user.last_seen_at', '>=', now()->subDays((int) $filters->lastSeenDays)))
            ->when($filters->language !== null, fn (Builder $query): Builder => $query
                ->whereRaw('lower(telegram_users.language_code) = ?', [$filters->language]))
            ->when($filters->includeTags !== [], fn (Builder $query): Builder => $query
                ->whereExists(fn (QueryBuilder $tags): QueryBuilder => $this->tagged($tags)
                    ->whereIn('bot_user_tag.tag_id', $filters->includeTags)))
            ->when($filters->excludeTags !== [], fn (Builder $query): Builder => $query
                ->whereNotExists(fn (QueryBuilder $tags): QueryBuilder => $this->tagged($tags)
                    ->whereIn('bot_user_tag.tag_id', $filters->excludeTags)));
    }

    public function count(Bot $bot, AudienceFilters $filters): int
    {
        return $this->query($bot, $filters)->count();
    }

    /**
     * Copies the current audience into the recipients of a broadcast, once, when sending starts.
     *
     * @return int The number of recipients.
     */
    public function freeze(Broadcast $broadcast): int
    {
        $now = now();

        $recipients = $this->query($broadcast->sendingBot(), $broadcast->audienceFilters())
            ->toBase()
            ->selectRaw('?, bot_user.telegram_user_id, ?, ?, ?', [
                $broadcast->id,
                RecipientStatus::Pending->value,
                $now,
                $now,
            ]);

        return DB::table('broadcast_recipients')->insertUsing(
            ['broadcast_id', 'telegram_user_id', 'status', 'created_at', 'updated_at'],
            $recipients,
        );
    }

    private function tagged(QueryBuilder $tags): QueryBuilder
    {
        return $tags->selectRaw('1')
            ->from('bot_user_tag')
            ->whereColumn('bot_user_tag.bot_id', 'bot_user.bot_id')
            ->whereColumn('bot_user_tag.telegram_user_id', 'bot_user.telegram_user_id');
    }
}
