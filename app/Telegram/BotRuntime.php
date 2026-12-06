<?php

declare(strict_types=1);

namespace App\Telegram;

use App\Models\Bot;
use App\Plugins\PluginNutgram;
use App\Plugins\PluginRuntime;
use App\Settings\GeneralSettings;
use App\Telegram\Pipeline\ControlFlood;
use App\Telegram\Pipeline\MaintenanceMode;
use App\Telegram\Pipeline\RecordUpdate;
use App\Telegram\Pipeline\SkipBannedUsers;
use App\Telegram\Pipeline\SkipEditedMessages;

/**
 * Builds the Nutgram instance that processes updates for one bot, in this order (§3, §4):
 * the pipeline middleware, the system's own handlers, then the handlers of the plugins enabled for the bot.
 */
final class BotRuntime
{
    /**
     * The pipeline stages, in the order they run (§3). Recording comes first, so a banned user's message is still kept,
     * and an edited message is recorded before it is skipped. Flood control and maintenance come after, so a user who is
     * ignored or told about maintenance is still recorded, and edits never count toward the limit (§6).
     *
     * @var list<class-string>
     */
    public const PIPELINE = [
        RecordUpdate::class,
        SkipBannedUsers::class,
        SkipEditedMessages::class,
        ControlFlood::class,
        MaintenanceMode::class,
    ];

    public function __construct(
        private readonly BotClientFactory $clients,
        private readonly BuiltInHandlers $builtIns,
        private readonly PluginRuntime $plugins,
        private readonly GeneralSettings $general,
    ) {}

    public function make(Bot $bot): PluginNutgram
    {
        return $this->makeWith($bot, $this->clients->make($bot->token, $bot->username, $bot));
    }

    /**
     * The same pipeline, handlers, and plugins on a client the caller built. The simulator uses its own transport this way (§9).
     */
    public function makeWith(Bot $bot, PluginNutgram $nutgram): PluginNutgram
    {
        // The owner's language applies to the bot's replies as well as to the panel (D-097).
        $this->general->applyLocale();

        $nutgram->attachBot($bot);

        // Nutgram runs global middleware in the order it was registered (D-059), so the list is registered as written.
        foreach (self::PIPELINE as $stage) {
            $nutgram->middleware($stage);
        }

        $this->builtIns->register($nutgram, $bot);
        $this->plugins->register($nutgram, $bot);

        return $nutgram;
    }
}
