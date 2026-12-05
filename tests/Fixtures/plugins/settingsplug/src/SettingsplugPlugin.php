<?php

namespace Plugins\Settingsplug;

use App\Plugins\Contracts\BotPlugin;
use App\Plugins\Contracts\HasSettings;
use App\Plugins\PluginContext;
use SergiX44\Nutgram\Nutgram;

/**
 * Has a required secret and an optional greeting. /greet replies with the greeting, read from the bot's settings.
 */
final class SettingsplugPlugin implements BotPlugin, HasSettings
{
    public function commands(): array
    {
        return ['greet' => 'يرد بالترحيب'];
    }

    public function settings(): array
    {
        return [
            ['key' => 'api_key', 'type' => 'text', 'label' => 'مفتاح الخدمة', 'required' => true, 'secret' => true, 'default' => ''],
            ['key' => 'greeting', 'type' => 'text', 'label' => 'عبارة الترحيب', 'required' => false, 'secret' => false, 'default' => 'أهلاً'],
        ];
    }

    public function register(Nutgram $bot, PluginContext $context): void
    {
        $bot->onCommand('greet', function (Nutgram $bot, PluginContext $context): void {
            $greeting = $context->setting('greeting', 'أهلاً');

            $bot->sendMessage(is_string($greeting) ? $greeting : 'أهلاً');
        });
    }
}
