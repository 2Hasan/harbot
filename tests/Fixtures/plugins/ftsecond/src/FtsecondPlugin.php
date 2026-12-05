<?php

namespace Plugins\Ftsecond;

use App\Plugins\Contracts\BotPlugin;
use App\Plugins\Contracts\HasFreeText;
use App\Plugins\PluginContext;
use SergiX44\Nutgram\Nutgram;

final class FtsecondPlugin implements BotPlugin, HasFreeText
{
    public function commands(): array
    {
        return [];
    }

    public function register(Nutgram $bot, PluginContext $context): void {}

    public function onFreeText(string $text, Nutgram $bot, PluginContext $context): bool
    {
        $bot->sendMessage('second:'.$text);

        return true;
    }
}
