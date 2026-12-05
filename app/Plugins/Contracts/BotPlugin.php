<?php

declare(strict_types=1);

namespace App\Plugins\Contracts;

use App\Plugins\PluginContext;
use SergiX44\Nutgram\Nutgram;

/**
 * The one contract every plugin implements (§4). The class is loaded from the plugin's src/ folder.
 */
interface BotPlugin
{
    /**
     * Commands shown in Telegram's menu, without the slash: ['sms' => 'إرسال رسالة نصية'].
     *
     * @return array<string, string>
     */
    public function commands(): array;

    /**
     * Registers the plugin's handlers: commands, callback queries, and conversations.
     * The bot is a PluginNutgram, which refuses anything outside the plugin's declared commands and its own
     * callback prefix (§4, D-009).
     */
    public function register(Nutgram $bot, PluginContext $context): void;
}
