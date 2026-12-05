<?php

namespace Plugins\Badsyntax;

use App\Plugins\Contracts\BotPlugin;

// Deliberately broken: the verifier must catch this in its own process and never load it in the panel.
final class BadsyntaxPlugin implements BotPlugin
{
    public function commands(): array
    {
        return [;
    }

    public function register(\SergiX44\Nutgram\Nutgram $bot, \App\Plugins\PluginContext $context): void {}
}
