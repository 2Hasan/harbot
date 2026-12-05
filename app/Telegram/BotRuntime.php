<?php

namespace App\Telegram;

use App\Models\Bot;
use App\Plugins\PluginNutgram;
use App\Plugins\PluginRuntime;
use App\Telegram\Pipeline\SkipEditedMessages;

/**
 * Builds the Nutgram instance that processes updates for one bot, in this order (§3, §4):
 * the pipeline middleware, the system's own handlers, then the handlers of the plugins enabled for the bot.
 */
final class BotRuntime
{
    /**
     * The pipeline stages, in order. Later phases add the user, flood, and maintenance stages (§3).
     *
     * @var list<class-string>
     */
    public const PIPELINE = [
        SkipEditedMessages::class,
    ];

    public function __construct(
        private readonly BotClientFactory $clients,
        private readonly BuiltInHandlers $builtIns,
        private readonly PluginRuntime $plugins,
    ) {}

    public function make(Bot $bot): PluginNutgram
    {
        $nutgram = $this->clients->make($bot->token, $bot->username);
        $nutgram->attachBot($bot);

        foreach (self::PIPELINE as $stage) {
            $nutgram->middleware($stage);
        }

        $this->builtIns->register($nutgram, $bot);
        $this->plugins->register($nutgram, $bot);

        return $nutgram;
    }
}
