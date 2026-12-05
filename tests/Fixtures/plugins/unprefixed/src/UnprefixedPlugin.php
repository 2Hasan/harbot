<?php

namespace Plugins\Unprefixed;

use App\Plugins\Contracts\BotPlugin;
use App\Plugins\PluginContext;
use SergiX44\Nutgram\Nutgram;

final class UnprefixedPlugin implements BotPlugin
{
    public function commands(): array
    {
        return [];
    }

    public function register(Nutgram $bot, PluginContext $context): void {}
}
