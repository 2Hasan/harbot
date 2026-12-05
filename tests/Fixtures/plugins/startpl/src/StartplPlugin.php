<?php

namespace Plugins\Startpl;

use App\Plugins\Contracts\BotPlugin;
use App\Plugins\Contracts\HasStartPayload;
use App\Plugins\PluginContext;
use SergiX44\Nutgram\Nutgram;

final class StartplPlugin implements BotPlugin, HasStartPayload
{
    public function commands(): array
    {
        return [];
    }

    public function register(Nutgram $bot, PluginContext $context): void {}

    public function onStart(string $payload, Nutgram $bot, PluginContext $context): void
    {
        $bot->sendMessage('got:'.$payload);
    }
}
