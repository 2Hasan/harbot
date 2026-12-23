<?php

declare(strict_types=1);

namespace App\Plugins;

use App\Audit\AuditLogger;
use App\Models\Bot;
use App\Models\Plugin;
use App\Models\PluginAssignment;
use App\Plugins\Contracts\HasSettings;
use App\Plugins\Contracts\ValidatesSettings;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * A plugin's settings (§4): the fields it declares, the values the owner saved, and the rules around them.
 *
 * A field belongs to a bot, set on the bot's page, or to the plugin, set once on the plugin's page and shared by every
 * bot. A secret is encrypted on its own, never shown back, and never logged. A bot cannot turn the plugin on while a
 * required field is empty.
 */
final class PluginSettings
{
    /** Stored beside the values: which of them are encrypted. */
    public const SECRET_KEYS = '__secret_keys';

    /** A form field named with this prefix and a secret's key removes that saved secret. */
    public const CLEAR_PREFIX = '__clear_';

    public function __construct(
        private readonly PluginRegistry $registry,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Every field the plugin declares, or none.
     *
     * @return list<SettingField>
     */
    public function fields(string $slug): array
    {
        $plugin = $this->instance($slug);

        if (! $plugin instanceof HasSettings) {
            return [];
        }

        try {
            return SettingField::listFrom($plugin->settings());
        } catch (Throwable $e) {
            Log::warning(sprintf('Plugin %s could not declare its settings: %s', $slug, $e->getMessage()));

            return [];
        }
    }

    /**
     * The fields set in one place: SettingField::SCOPE_BOT or SettingField::SCOPE_PLUGIN.
     *
     * @return list<SettingField>
     */
    public function fieldsFor(string $slug, string $scope): array
    {
        return array_values(array_filter($this->fields($slug), fn (SettingField $field): bool => $field->scope === $scope));
    }

    /**
     * Saves the fields set on the bot's page.
     *
     * @param  array<string, mixed>  $input
     *
     * @throws SettingsRejected when the plugin does not accept the values
     */
    public function saveForBot(Bot $bot, Plugin $plugin, array $input): void
    {
        $assignment = PluginAssignment::query()->firstOrCreate(
            ['bot_id' => $bot->id, 'plugin_id' => $plugin->id],
            ['enabled' => false, 'free_text' => false, 'free_text_priority' => 100],
        );

        $stored = $this->merge($this->fieldsFor($plugin->slug, SettingField::SCOPE_BOT), $assignment->settings ?? [], $input);

        $this->check($plugin, [...$this->readable($plugin->settings ?? [], $plugin->slug), ...$this->readable($stored, $plugin->slug)], $bot);

        $assignment->update(['settings' => $stored]);

        $this->audit->record('plugin.settings_saved', $bot, ['plugin' => $plugin->slug, 'keys' => $this->valueKeys($stored)]);
    }

    /**
     * Saves the fields shared by every bot, set on the plugin's page.
     *
     * @param  array<string, mixed>  $input
     *
     * @throws SettingsRejected when the plugin does not accept the values
     */
    public function saveForPlugin(Plugin $plugin, array $input): void
    {
        $stored = $this->merge($this->fieldsFor($plugin->slug, SettingField::SCOPE_PLUGIN), $plugin->settings ?? [], $input);

        $this->check($plugin, $this->readable($stored, $plugin->slug), null);

        $plugin->update(['settings' => $stored]);

        $this->audit->record('plugin.settings_saved', $plugin, [
            'plugin' => $plugin->slug,
            'scope' => SettingField::SCOPE_PLUGIN,
            'keys' => $this->valueKeys($stored),
        ]);
    }

    /**
     * A setting as the plugin reads it: the bot's value, or else the shared one, with a secret decrypted. While neither
     * is saved, $default, and then the field's own default.
     */
    public function value(Bot $bot, string $slug, string $key, mixed $default = null): mixed
    {
        $plugin = Plugin::query()->where('slug', $slug)->first();

        if ($plugin !== null) {
            $assignment = PluginAssignment::query()
                ->where('bot_id', $bot->id)
                ->where('plugin_id', $plugin->id)
                ->first();

            foreach ([$assignment->settings ?? [], $plugin->settings ?? []] as $stored) {
                if (array_key_exists($key, $stored)) {
                    return $this->read($stored, $key, $slug) ?? $default;
                }
            }
        }

        if ($default !== null) {
            return $default;
        }

        foreach ($this->fields($slug) as $field) {
            if ($field->key === $key) {
                return $field->default;
            }
        }

        return null;
    }

    /**
     * The labels of the required fields that are still empty for a bot: its own, and the shared ones. With $scope, only
     * the fields set in that place. A field's default counts as a value.
     *
     * @return list<string>
     */
    public function missing(Plugin $plugin, ?PluginAssignment $assignment, ?string $scope = null): array
    {
        $missing = [];

        foreach ($this->fields($plugin->slug) as $field) {
            if (! $field->required || ($scope !== null && $field->scope !== $scope)) {
                continue;
            }

            $stored = $field->scope === SettingField::SCOPE_PLUGIN ? ($plugin->settings ?? []) : ($assignment->settings ?? []);

            if (! SettingField::isFilled($stored[$field->key] ?? null) && ! SettingField::isFilled($field->default)) {
                $missing[] = $field->label();
            }
        }

        return $missing;
    }

    /**
     * The values to put in a form: what is saved, or else the field's default. A secret is never sent back (§4).
     *
     * @param  list<SettingField>  $fields
     * @param  array<string, mixed>  $stored
     * @return array<string, mixed>
     */
    public function formValues(array $fields, array $stored): array
    {
        $values = [];

        foreach ($fields as $field) {
            if (! $field->secret) {
                $values[$field->key] = array_key_exists($field->key, $stored) ? $stored[$field->key] : $field->default;
            }
        }

        return $values;
    }

    /**
     * Whether a secret has a saved value, so the form can say that leaving it empty keeps it.
     *
     * @param  array<string, mixed>  $stored
     */
    public function hasSecret(array $stored, string $key): bool
    {
        return in_array($key, $this->secretKeys($stored), true) && SettingField::isFilled($stored[$key] ?? null);
    }

    /**
     * The values to store: each field from the input, cast to its type. A secret is encrypted, an empty secret keeps
     * the saved one, and a ticked removal box drops it. Values of fields no longer declared are dropped.
     *
     * @param  list<SettingField>  $fields
     * @param  array<string, mixed>  $stored
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function merge(array $fields, array $stored, array $input): array
    {
        $values = [];
        $secrets = [];
        $saved = $this->secretKeys($stored);

        foreach ($fields as $field) {
            $raw = $input[$field->key] ?? null;

            if (! $field->secret) {
                $values[$field->key] = $field->cast($raw);

                continue;
            }

            if (is_string($raw) && trim($raw) !== '') {
                $values[$field->key] = Crypt::encryptString(trim($raw));
                $secrets[] = $field->key;
            } elseif (in_array($field->key, $saved, true) && ($input[self::CLEAR_PREFIX.$field->key] ?? false) !== true) {
                $values[$field->key] = $stored[$field->key] ?? null;
                $secrets[] = $field->key;
            }
        }

        return [...$values, self::SECRET_KEYS => $secrets];
    }

    /**
     * Lets the plugin refuse the values before anything is saved. An exception counts as a refusal and is logged with
     * the secret values masked.
     *
     * @param  array<string, mixed>  $values
     *
     * @throws SettingsRejected
     */
    private function check(Plugin $plugin, array $values, ?Bot $bot): void
    {
        $instance = $this->instance($plugin->slug);

        if (! $instance instanceof ValidatesSettings) {
            return;
        }

        try {
            $errors = $instance->validateSettings($values, $bot);
        } catch (Throwable $e) {
            $secrets = array_filter(
                array_map(fn (SettingField $field): mixed => $field->secret ? ($values[$field->key] ?? null) : null, $this->fields($plugin->slug)),
                fn (mixed $value): bool => is_string($value) && $value !== '',
            );

            Log::warning(sprintf('Plugin %s could not check its settings: %s', $plugin->slug, str_replace($secrets, '***', $e->getMessage())));

            $reason = __('plugins.errors.settings_check_failed');

            throw new SettingsRejected([is_string($reason) ? $reason : 'settings_check_failed']);
        }

        $labels = [];

        foreach ($this->fields($plugin->slug) as $field) {
            $labels[$field->key] = $field->label();
        }

        $reasons = [];

        foreach ($errors as $key => $message) {
            if ($message !== '') {
                $reasons[] = isset($labels[$key]) ? $labels[$key].': '.$message : $message;
            }
        }

        if ($reasons !== []) {
            throw new SettingsRejected($reasons);
        }
    }

    /**
     * The stored values with each secret decrypted, for the plugin's own check.
     *
     * @param  array<string, mixed>  $stored
     * @return array<string, mixed>
     */
    private function readable(array $stored, string $slug): array
    {
        $values = [];

        foreach (array_keys($stored) as $key) {
            if ($key !== self::SECRET_KEYS) {
                $values[$key] = $this->read($stored, $key, $slug);
            }
        }

        return $values;
    }

    /**
     * One stored value, decrypted when it is a secret. Null when it cannot be decrypted.
     *
     * @param  array<string, mixed>  $stored
     */
    private function read(array $stored, string $key, string $slug): mixed
    {
        $value = $stored[$key] ?? null;

        if (! in_array($key, $this->secretKeys($stored), true)) {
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
     * @param  array<string, mixed>  $stored
     * @return list<string>
     */
    private function secretKeys(array $stored): array
    {
        $keys = $stored[self::SECRET_KEYS] ?? [];

        return is_array($keys) ? array_values(array_filter($keys, 'is_string')) : [];
    }

    /**
     * The keys of the saved values, for the audit log, which never holds the values themselves.
     *
     * @param  array<string, mixed>  $stored
     * @return list<string>
     */
    private function valueKeys(array $stored): array
    {
        return array_values(array_filter(array_map('strval', array_keys($stored)), fn (string $key): bool => $key !== self::SECRET_KEYS));
    }

    private function instance(string $slug): ?object
    {
        $manifest = $this->registry->manifest($slug);

        return $manifest === null ? null : $this->registry->instantiate($manifest);
    }
}
