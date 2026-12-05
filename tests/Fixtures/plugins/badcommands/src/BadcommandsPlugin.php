<?php

namespace Plugins\Badcommands;

use App\Plugins\Contracts\BotPlugin;
use App\Plugins\PluginContext;
use SergiX44\Nutgram\Nutgram;

final class BadcommandsPlugin implements BotPlugin
{
    public function commands(): array
    {
        // Declares pong, while plugin.json declares ping: the verifier must refuse the package.
        return ['pong' => 'اختبار'];
    }

    public function register(Nutgram $bot, PluginContext $context): void {}
}
