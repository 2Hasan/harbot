<?php

declare(strict_types=1);

namespace App\Plugins;

use App\Audit\AuditLogger;
use App\Models\Bot;
use App\Models\Plugin;
use App\Models\PluginAssignment;
use App\Plugins\Contracts\HasFreeText;
use App\Plugins\Contracts\HasLifecycle;
use App\Telegram\BotCommands;
use App\Telegram\BotRuntime;
use App\Telegram\TelegramApi;
use App\Telegram\TelegramApiException;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Which plugins run on which bot, and with which settings (§4, per-bot assignment).
 *
 * Enabling is refused until the required settings are filled, and when it would push the bot past the command
 * limit. Every change to what a bot runs also sets the bot's command menu again.
 */
final class PluginAssignments
{
    /** Telegram accepts at most 100 commands per bot, including /start and /help (§4). */
    public const COMMAND_LIMIT = 100;

    private const BUILT_IN_COMMANDS = 2;

    private const MAX_PRIORITY = 999;

    public function __construct(
        private readonly PluginRegistry $registry,
        private readonly BotRuntime $runtime,
        private readonly BotCommands $commands,
        private readonly TelegramApi $api,
        private readonly AuditLogger $audit,
        private readonly PluginSettings $settings,
    ) {}

    /**
     * Gives a new bot a row for every installed plugin. A default-enabled plugin starts on, when its required
     * settings can be filled (§3, §4).
     */
    public function ensureFor(Bot $bot): void
    {
        foreach (Plugin::query()->where('status', 'installed')->get() as $plugin) {
            $manifest = $this->registry->manifest($plugin->slug);
            $enabled = $manifest?->defaultEnabled === true && $this->settings->missing($plugin, null) === [];

            $this->attach($bot, $plugin, $enabled);
        }
    }

    /**
     * An installed plugin gets a row on every existing bot, off until the owner turns it on (§4).
     */
    public function ensureForPlugin(Plugin $plugin): void
    {
        foreach (Bot::query()->get() as $bot) {
            $this->attach($bot, $plugin, false);
        }
    }

    /**
     * Turns the plugin on for the bot.
     *
     * @throws PackageException when a required setting is empty, or the command limit would be passed
     */
    public function enable(Bot $bot, Plugin $plugin): void
    {
        $manifest = $this->manifestOf($plugin);
        $assignment = $this->assignmentOf($bot, $plugin);

        // The shared settings are filled on the plugin page, so the message says where to go.
        $shared = $this->settings->missing($plugin, $assignment, SettingField::SCOPE_PLUGIN);
        $own = $this->settings->missing($plugin, $assignment, SettingField::SCOPE_BOT);

        if ($own !== []) {
            throw PackageException::because('needs_setup', ['fields' => implode(__('app.list_separator'), $own)]);
        }

        if ($shared !== []) {
            throw PackageException::because('needs_shared_setup', ['fields' => implode(__('app.list_separator'), $shared)]);
        }

        $this->guardCommandLimit($bot, $manifest);

        $assignment->update(['enabled' => true]);
        $this->lifecycle($bot, $manifest, enabling: true);
        $this->syncCommands($bot);
        $this->audit->record('plugin.enabled', $bot, ['plugin' => $plugin->slug]);
    }

    public function disable(Bot $bot, Plugin $plugin): void
    {
        $manifest = $this->registry->manifest($plugin->slug);

        $this->assignmentOf($bot, $plugin)->update(['enabled' => false]);

        if ($manifest !== null) {
            $this->lifecycle($bot, $manifest, enabling: false);
        }

        $this->syncCommands($bot);
        $this->audit->record('plugin.disabled', $bot, ['plugin' => $plugin->slug]);
    }

    /**
     * Sets whether the plugin takes the bot's free-text messages, and its place in the priority order (§4).
     *
     * @throws PackageException when the plugin does not implement HasFreeText
     */
    public function setFreeText(Bot $bot, Plugin $plugin, bool $on, int $priority): void
    {
        $manifest = $this->manifestOf($plugin);

        if ($on && ! $this->registry->instantiate($manifest) instanceof HasFreeText) {
            throw PackageException::because('no_free_text');
        }

        $priority = max(0, min(self::MAX_PRIORITY, $priority));

        $this->assignmentOf($bot, $plugin)->update([
            'free_text' => $on,
            'free_text_priority' => $priority,
        ]);

        $this->audit->record('plugin.free_text', $bot, [
            'plugin' => $plugin->slug,
            'enabled' => $on,
            'priority' => $priority,
        ]);
    }

    /**
     * Enables the plugin on every bot where it can be enabled. A bot that cannot take it is counted as skipped.
     *
     * @return array{enabled: int, skipped: int}
     */
    public function enableForAll(Plugin $plugin): array
    {
        $enabled = 0;
        $skipped = 0;

        foreach (Bot::query()->get() as $bot) {
            try {
                $this->enable($bot, $plugin);
                $enabled++;
            } catch (PackageException) {
                $skipped++;
            }
        }

        return ['enabled' => $enabled, 'skipped' => $skipped];
    }

    /**
     * Sets the bot's command menu to what its enabled plugins now provide (§4, syncCommands).
     */
    public function syncCommands(Bot $bot): void
    {
        try {
            $this->api->setCommands($bot->token, $this->commands->forBot($bot));
        } catch (TelegramApiException $e) {
            Log::warning(sprintf('Bot %d could not sync its commands: %s', $bot->id, $e->getMessage()));
        }
    }

    private function attach(Bot $bot, Plugin $plugin, bool $enabled): PluginAssignment
    {
        return PluginAssignment::query()->firstOrCreate(
            ['bot_id' => $bot->id, 'plugin_id' => $plugin->id],
            ['enabled' => $enabled, 'free_text' => false, 'free_text_priority' => 100, 'settings' => null],
        );
    }

    private function assignmentOf(Bot $bot, Plugin $plugin): PluginAssignment
    {
        return $this->attach($bot, $plugin, false);
    }

    private function manifestOf(Plugin $plugin): PluginManifest
    {
        return $this->registry->manifest($plugin->slug) ?? throw PackageException::because('not_installed');
    }

    /**
     * Refuses the change when the bot would pass the command limit with this plugin's commands added (§4).
     */
    private function guardCommandLimit(Bot $bot, PluginManifest $manifest): void
    {
        $total = self::BUILT_IN_COMMANDS + count($manifest->commands);

        $others = PluginAssignment::query()
            ->where('bot_id', $bot->id)
            ->where('enabled', true)
            ->with('plugin')
            ->get();

        foreach ($others as $assignment) {
            $slug = $assignment->plugin?->slug;

            if (! is_string($slug) || $slug === $manifest->slug) {
                continue;
            }

            $other = $this->registry->manifest($slug);
            $total += $other === null ? 0 : count($other->commands);
        }

        if ($total > self::COMMAND_LIMIT) {
            throw PackageException::because('command_limit', ['limit' => (string) self::COMMAND_LIMIT]);
        }
    }

    /**
     * Runs the plugin's enabledFor() or disabledFor() hook. A hook that throws is logged.
     */
    private function lifecycle(Bot $bot, PluginManifest $manifest, bool $enabling): void
    {
        try {
            $plugin = $this->registry->instantiate($manifest);

            if (! $plugin instanceof HasLifecycle) {
                return;
            }

            $context = new PluginContext($bot, $manifest->slug, $this->runtime->make($bot));

            if ($enabling) {
                $plugin->enabledFor($context);
            } else {
                $plugin->disabledFor($context);
            }
        } catch (Throwable $e) {
            Log::error(sprintf('Lifecycle hook of plugin %s failed: %s', $manifest->slug, $e->getMessage()));
        }
    }
}
