<?php

declare(strict_types=1);

namespace App\Operations;

use App\Enums\MessageDirection;
use App\Enums\MessageType;
use App\Models\Bot;
use App\Models\BotUser;
use App\Models\Chat;
use App\Models\Message;
use App\Models\TelegramUser;

/**
 * Keeps the record of rate limiting in the history (§6). An ignored message is still stored, and it is marked.
 */
final class RateLimitRecord
{
    /**
     * Marks the message an ignored update stored. A message is found by its chat and its message id. A callback press is
     * found by its user and its data, the latest one not yet marked.
     *
     * @param  array<mixed>  $update
     */
    public function mark(Bot $bot, array $update): void
    {
        $message = $update['message'] ?? null;

        if (is_array($message)) {
            $chat = $message['chat'] ?? null;
            $messageId = $message['message_id'] ?? null;

            if (! is_array($chat) || ! is_int($messageId)) {
                return;
            }

            Message::query()
                ->where('bot_id', $bot->id)
                ->where('direction', MessageDirection::In->value)
                ->where('telegram_message_id', $messageId)
                ->whereIn('chat_id', Chat::query()
                    ->select('id')
                    ->where('bot_id', $bot->id)
                    ->where('telegram_chat_id', is_numeric($chat['id'] ?? null) ? (int) $chat['id'] : 0))
                ->update(['is_rate_limited' => true]);

            return;
        }

        $callback = $update['callback_query'] ?? null;

        if (! is_array($callback)) {
            return;
        }

        $from = $callback['from'] ?? null;
        $data = is_string($callback['data'] ?? null) ? $callback['data'] : '';

        if (! is_array($from) || ! is_numeric($from['id'] ?? null)) {
            return;
        }

        Message::query()
            ->where('bot_id', $bot->id)
            ->where('direction', MessageDirection::In->value)
            ->where('type', MessageType::Callback->value)
            ->where('text', $data)
            ->where('is_rate_limited', false)
            ->whereIn('telegram_user_id', TelegramUser::query()
                ->select('id')
                ->where('telegram_id', (int) $from['id']))
            ->latest('id')
            ->first()
            ?->update(['is_rate_limited' => true]);
    }

    /**
     * Counts one time a user hit the limit. A user who hits it repeatedly is shown in the users table.
     */
    public function countHit(Bot $bot, int $telegramId): void
    {
        BotUser::query()
            ->where('bot_id', $bot->id)
            ->whereIn('telegram_user_id', TelegramUser::query()->select('id')->where('telegram_id', $telegramId))
            ->increment('rate_limited_count');
    }
}
