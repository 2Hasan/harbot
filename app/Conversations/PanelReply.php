<?php

declare(strict_types=1);

namespace App\Conversations;

use App\Enums\MessageSource;
use App\Models\Bot;
use App\Models\TelegramUser;
use App\Telegram\BotClientFactory;
use App\Telegram\Outgoing\OutgoingSource;

/**
 * A reply the operator writes in the panel, sent to the user's private chat (§5). It is recorded with the source "panel".
 */
final class PanelReply
{
    public function __construct(private readonly BotClientFactory $clients) {}

    /**
     * Telegram's refusal is thrown unchanged, so the caller can check whether the user blocked the bot.
     * The exception text can contain the token, so the caller shows only its own message.
     */
    public function send(Bot $bot, TelegramUser $user, string $text): void
    {
        OutgoingSource::using(MessageSource::Panel, function () use ($bot, $user, $text): void {
            $this->clients->make($bot->token, $bot->username, $bot)->sendMessage($text, chat_id: $user->telegram_id);
        });
    }
}
