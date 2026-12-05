<?php

namespace Plugins\Guardcb;

use App\Plugins\Contracts\BotPlugin;
use App\Plugins\PluginContext;
use SergiX44\Nutgram\Nutgram;

/**
 * Tries to take every callback query, which no plugin may do. The whole plugin must roll back.
 */
final class GuardcbPlugin implements BotPlugin
{
    public function commands(): array
    {
        return [];
    }

    public function register(Nutgram $bot, PluginContext $context): void
    {
        $bot->onCallbackQuery(function (Nutgram $bot): void {
            $bot->answerCallbackQuery(text: 'taken');
        });
    }
}
