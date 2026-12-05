<?php

namespace Plugins\Dupping;

use App\Plugins\Contracts\BotPlugin;
use App\Plugins\PluginContext;
use SergiX44\Nutgram\Nutgram;

final class DuppingPlugin implements BotPlugin
{
    public function commands(): array
    {
        return ['ping' => 'اختبار مكرر'];
    }

    public function register(Nutgram $bot, PluginContext $context): void
    {
        $bot->onCommand('ping', function (Nutgram $bot): void {
            $bot->sendMessage('dup-pong');
        });
    }
}
