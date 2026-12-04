<?php

namespace App\Telegram;

use BackedEnum;
use SergiX44\Nutgram\Nutgram;

/**
 * The commands and fallbacks every bot has (§3). /ping is temporary: it proves the flow end to end
 * and is removed in phase 3, when the example plugin takes over.
 */
final class BuiltInHandlers
{
    public static function register(Nutgram $bot): void
    {
        $bot->onCommand('start', fn (Nutgram $bot) => $bot->sendMessage(__('telegram.replies.start')));
        $bot->onCommand('help', fn (Nutgram $bot) => $bot->sendMessage(__('telegram.replies.help')));
        $bot->onCommand('ping', fn (Nutgram $bot) => $bot->sendMessage(__('telegram.replies.ping')));

        $bot->fallback(function (Nutgram $bot): void {
            // Every callback must be answered, or the user's button keeps spinning (§3).
            if ($bot->callbackQuery() !== null) {
                $bot->answerCallbackQuery(text: __('telegram.replies.callback_unhandled'));

                return;
            }

            // In groups the bot stays silent about unknown commands (§3).
            if (! self::isPrivateChat($bot) || ! str_starts_with((string) $bot->message()?->text, '/')) {
                return;
            }

            $bot->sendMessage(__('telegram.replies.unknown_command'));
        });
    }

    private static function isPrivateChat(Nutgram $bot): bool
    {
        $type = $bot->chat()?->type;

        return ($type instanceof BackedEnum ? $type->value : $type) === 'private';
    }
}
