<?php

namespace Plugins\Withmigration;

use App\Plugins\Contracts\BotPlugin;
use App\Plugins\PluginContext;
use SergiX44\Nutgram\Nutgram;

final class WithmigrationPlugin implements BotPlugin
{
    public function commands(): array
    {
        return [];
    }

    public function register(Nutgram $bot, PluginContext $context): void {}
}
