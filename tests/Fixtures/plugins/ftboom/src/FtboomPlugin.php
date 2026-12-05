<?php

namespace Plugins\Ftboom;

use App\Plugins\Contracts\BotPlugin;
use App\Plugins\Contracts\HasFreeText;
use App\Plugins\PluginContext;
use RuntimeException;
use SergiX44\Nutgram\Nutgram;

final class FtboomPlugin implements BotPlugin, HasFreeText
{
    public function commands(): array
    {
        return [];
    }

    public function register(Nutgram $bot, PluginContext $context): void {}

    public function onFreeText(string $text, Nutgram $bot, PluginContext $context): bool
    {
        throw new RuntimeException('boom');
    }
}
