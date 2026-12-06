<?php

declare(strict_types=1);

namespace App\Plugins;

use App\Audit\AuditLogger;
use App\Models\Bot;
use App\Models\Plugin;
use App\Models\PluginAssignment;
use App\Plugins\Contracts\HasFreeText;
use App\Plugins\Contracts\HasLifecycle;
use App\Plugins\Contracts\HasSettings;
use App\Telegram\BotCommands;
use App\Telegram\BotRuntime;
use App\Telegram\TelegramApi;
use App\Telegram\TelegramApiException;
use Illuminate\Support\Facades\Crypt;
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

    /** Settings key that lists which stored keys are encrypted. */
    private const SECRET_KEYS = '__secret_keys';

    private const MAX_PRIORITY = 999;

    public function __construct(
        private readonly PluginRegistry $registry,
        private readonly BotRuntime $runtime,
        private readonly BotCommands $commands,
        private readonly TelegramApi $api,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Gives a new bot a row for every installed plugin. A default-enabled plugin starts on, when its required
     * settings can be filled (§3, §4).
     */
    public function ensureFor(Bot $bot): void
    {
        foreach (Plugin::query()->where('status', 'installed')->get() as $plugin) {
            $manifest = $this->registry->manifest($plugin->slug);
            $enabled = $manifest?->defaultEnabled === true && $this->missingRequired($plugin->slug, []) === [];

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

        $missing = $this->missingRequired($plugin->slug, $this->storedSettings($assignment));

        if ($missing !== []) {
            throw PackageException::because('needs_setup', ['fields' => implode(__('app.list_separator'), $missing)]);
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
     * Stores the plugin's settings for the bot. A secret is encrypted, and an empty secret keeps the stored value.
     *
     * @param  array<string, mixed>  $input
     */
    public function saveSettings(Bot $bot, Plugin $plugin, array $input): void
    {
        $assignment = $this->assignmentOf($bot, $plugin);
        $stored = $this->storedSettings($assignment);
        $secrets = $this->secretKeys($assignment);
        $values = [];

        foreach ($this->fieldsOf($plugin->slug) as $field) {
            $key = is_string($field['key'] ?? null) ? $field['key'] : '';

            if ($key === '') {
                continue;
            }

            $raw = $input[$key] ?? null;

            if ($this->isSecret($field)) {
                if (is_string($raw) && $raw !== '') {
                    $values[$key] = Crypt::encryptString($raw);
                    $secrets[] = $key;
                } elseif (array_key_exists($key, $stored)) {
                    $values[$key] = $stored[$key];
                    $secrets[] = $key;
                }

                continue;
            }

            $values[$key] = $this->castValue($field, $raw);
        }

        $assignment->update([
            'settings' => [...$values, self::SECRET_KEYS => array_values(array_unique($secrets))],
        ]);

        $this->audit->record('plugin.settings_saved', $bot, [
            'plugin' => $plugin->slug,
            'keys' => array_keys($values),
        ]);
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
     * A stored setting, with a secret decrypted. Null when it is not set.
     */
    public function setting(Bot $bot, string $slug, string $key): mixed
    {
        $plugin = Plugin::query()->where('slug', $slug)->first();

        if ($plugin === null) {
            return null;
        }

        $assignment = PluginAssignment::query()
            ->where('bot_id', $bot->id)
            ->where('plugin_id', $plugin->id)
            ->first();

        if ($assignment === null) {
            return null;
        }

        $stored = $this->storedSettings($assignment);

        if (! array_key_exists($key, $stored)) {
            return null;
        }

        $value = $stored[$key];

        if (! in_array($key, $this->secretKeys($assignment), true)) {
            return $value;
        }

        try {
            return is_string($value) ? Crypt::decryptString($value) : null;
        } catch (Throwable) {
            Log::error('A plugin secret could not be decrypted. The APP_KEY may have changed.', ['plugin' => $slug]);

            return null;
        }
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

    /**
     * The settings fields a plugin declares (HasSettings), or none.
     *
     * @return list<array<string, mixed>>
     */
    public function fieldsOf(string $slug): array
    {
        $manifest = $this->registry->manifest($slug);

        if ($manifest === null) {
            return [];
        }

        $plugin = $this->registry->instantiate($manifest);

        if (! $plugin instanceof HasSettings) {
            return [];
        }

        return array_values(array_filter($plugin->settings(), 'is_array'));
    }

    /**
     * The labels of the required settings that have no value yet.
     *
     * @param  array<string, mixed>  $stored
     * @return list<string>
     */
    public function missingRequired(string $slug, array $stored): array
    {
        $missing = [];

        foreach ($this->fieldsOf($slug) as $field) {
            if (($field['required'] ?? false) !== true) {
                continue;
            }

            $key = is_string($field['key'] ?? null) ? $field['key'] : '';
            $value = $stored[$key] ?? null;

            if ($value === null || $value === '') {
                $missing[] = is_string($field['label'] ?? null) ? $field['label'] : $key;
            }
        }

        return $missing;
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
     * @return array<string, mixed>
     */
    private function storedSettings(PluginAssignment $assignment): array
    {
        return $assignment->settings ?? [];
    }

    /**
     * @return list<string>
     */
    private function secretKeys(PluginAssignment $assignment): array
    {
        $keys = $this->storedSettings($assignment)[self::SECRET_KEYS] ?? [];

        return is_array($keys) ? array_values(array_filter($keys, 'is_string')) : [];
    }

    /**
     * @param  array<string, mixed>  $field
     */
    private function isSecret(array $field): bool
    {
        return ($field['secret'] ?? false) === true;
    }

    /**
     * @param  array<string, mixed>  $field
     */
    private function castValue(array $field, mixed $raw): mixed
    {
        return match ($field['type'] ?? 'text') {
            'number' => is_numeric($raw) ? 0 + $raw : null,
            'bool' => filter_var($raw, FILTER_VALIDATE_BOOLEAN),
            default => is_scalar($raw) ? trim((string) $raw) : '',
        };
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
