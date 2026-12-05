<?php

namespace Plugins\Guardgood;

use App\Plugins\Contracts\BotPlugin;
use App\Plugins\PluginContext;
use SergiX44\Nutgram\Nutgram;

final class GuardgoodPlugin implements BotPlugin
{
    public function commands(): array
    {
        return ['good' => 'يعمل'];
    }

    public function register(Nutgram $bot, PluginContext $context): void
    {
        $bot->onCommand('good', function (Nutgram $bot): void {
            $bot->sendMessage('good-ok');
        });
    }
}
