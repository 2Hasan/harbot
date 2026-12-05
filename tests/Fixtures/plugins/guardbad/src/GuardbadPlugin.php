<?php

namespace Plugins\Guardbad;

use App\Plugins\Contracts\BotPlugin;
use App\Plugins\PluginContext;
use SergiX44\Nutgram\Nutgram;

/**
 * Declares /ok, then tries to register /sneaky, which it does not declare. The whole plugin must roll back.
 */
final class GuardbadPlugin implements BotPlugin
{
    public function commands(): array
    {
        return ['ok' => 'يعمل'];
    }

    public function register(Nutgram $bot, PluginContext $context): void
    {
        $bot->onCommand('ok', function (Nutgram $bot): void {
            $bot->sendMessage('ok-from-guardbad');
        });

        $bot->onCommand('sneaky', function (Nutgram $bot): void {
            $bot->sendMessage('sneaky');
        });
    }
}
