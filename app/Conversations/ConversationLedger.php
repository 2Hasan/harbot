<?php

declare(strict_types=1);

namespace App\Conversations;

use App\Enums\UserStatus;
use App\Models\Bot;
use App\Models\BotUser;
use App\Models\Chat;
use App\Models\TelegramUser;

/**
 * The shared writes for users, chats, and their status with one bot (§5, §10).
 *
 * Both recorders use it, so the rules for a user or a chat live in one place. Users and chats are upserted,
 * because two chats can meet the same user at the same moment.
 */
final class ConversationLedger
{
    /**
     * The Telegram user, created or refreshed from the latest data Telegram sent.
     *
     * @param  array<mixed>  $from  A Telegram user object.
     */
    public function user(array $from): TelegramUser
    {
        $telegramId = $this->intOf($from['id'] ?? null);
        $now = now();

        TelegramUser::query()->upsert([[
            'telegram_id' => $telegramId,
            'first_name' => $this->stringOr($from['first_name'] ?? null, ''),
            'last_name' => $this->stringOrNull($from['last_name'] ?? null),
            'username' => $this->stringOrNull($from['username'] ?? null),
            'language_code' => $this->stringOrNull($from['language_code'] ?? null),
            'is_premium' => ($from['is_premium'] ?? false) === true,
            'created_at' => $now,
            'updated_at' => $now,
        ]], ['telegram_id'], ['first_name', 'last_name', 'username', 'language_code', 'is_premium', 'updated_at']);

        return TelegramUser::query()->where('telegram_id', $telegramId)->firstOrFail();
    }

    /**
     * The chat, created or refreshed. A member status is set only when the update carries one.
     *
     * @param  array<mixed>  $chat  A Telegram chat object.
     */
    public function chat(Bot $bot, array $chat, ?string $memberStatus = null): Chat
    {
        $telegramChatId = $this->intOf($chat['id'] ?? null);
        $now = now();

        Chat::query()->upsert([[
            'bot_id' => $bot->id,
            'telegram_chat_id' => $telegramChatId,
            'type' => $this->stringOr($chat['type'] ?? null, 'private'),
            'title' => $this->stringOrNull($chat['title'] ?? null),
            'created_at' => $now,
            'updated_at' => $now,
        ]], ['bot_id', 'telegram_chat_id'], ['type', 'title', 'updated_at']);

        if ($memberStatus !== null) {
            Chat::query()
                ->where('bot_id', $bot->id)
                ->where('telegram_chat_id', $telegramChatId)
                ->update(['member_status' => $memberStatus]);
        }

        return Chat::query()->where('bot_id', $bot->id)->where('telegram_chat_id', $telegramChatId)->firstOrFail();
    }

    /**
     * Records that the user was seen by this bot. The first sight sets the first seen time, every sight sets the last seen time,
     * and a counted message raises the message count. A status that was set by hand is never changed here.
     */
    public function touch(Bot $bot, TelegramUser $user, bool $countsAsMessage): void
    {
        $now = now();

        BotUser::query()->upsert([[
            'bot_id' => $bot->id,
            'telegram_user_id' => $user->id,
            'status' => UserStatus::Active->value,
            'first_seen_at' => $now,
            'last_seen_at' => $now,
            'message_count' => 0,
            'rate_limited_count' => 0,
            'created_at' => $now,
            'updated_at' => $now,
        ]], ['bot_id', 'telegram_user_id'], ['last_seen_at', 'updated_at']);

        if ($countsAsMessage) {
            BotUser::query()
                ->where('bot_id', $bot->id)
                ->where('telegram_user_id', $user->id)
                ->increment('message_count');
        }
    }

    /**
     * The user has blocked the bot. Only an active user changes, so a banned user keeps the ban.
     */
    public function blocked(Bot $bot, int $telegramId): void
    {
        $this->setStatus($bot, $telegramId, UserStatus::Active, UserStatus::BlockedBot);
    }

    /**
     * The user has started the bot again. Only a blocked user changes back.
     */
    public function reactivate(Bot $bot, int $telegramId): void
    {
        $this->setStatus($bot, $telegramId, UserStatus::BlockedBot, UserStatus::Active);
    }

    private function setStatus(Bot $bot, int $telegramId, UserStatus $from, UserStatus $to): void
    {
        BotUser::query()
            ->where('bot_id', $bot->id)
            ->whereIn('telegram_user_id', TelegramUser::query()->select('id')->where('telegram_id', $telegramId))
            ->where('status', $from->value)
            ->update(['status' => $to->value]);
    }

    private function intOf(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }

    private function stringOr(mixed $value, string $default): string
    {
        return is_string($value) && $value !== '' ? $value : $default;
    }

    private function stringOrNull(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }
}
