<?php

namespace Plugins\Badsettings;

use App\Plugins\Contracts\BotPlugin;
use App\Plugins\Contracts\HasSettings;
use App\Plugins\PluginContext;
use SergiX44\Nutgram\Nutgram;

/**
 * Declares a settings field of a type Harbot does not know, so plugin:verify must refuse it.
 */
final class BadsettingsPlugin implements BotPlugin, HasSettings
{
    public function commands(): array
    {
        return [];
    }

    public function settings(): array
    {
        return [['key' => 'colour', 'type' => 'color', 'label' => 'اللون']];
    }

    public function register(Nutgram $bot, PluginContext $context): void {}
}
