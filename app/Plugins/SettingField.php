<?php

declare(strict_types=1);

namespace App\Plugins;

use InvalidArgumentException;

/**
 * One field of a plugin's settings (§4), read from the plain array the plugin declares in settings(), so a plugin needs
 * no class of Harbot's to declare it:
 *
 *     ['key' => 'api_key', 'type' => 'text', 'secret' => true, 'required' => true, 'scope' => 'plugin',
 *      'label' => ['en' => 'API key', 'ar' => 'مفتاح الخدمة']]
 *
 * A label, a help text, a placeholder, and an option's label are one string, or one string per language.
 */
final readonly class SettingField
{
    /** Text, several lines of text, a number, an on/off switch, one choice from a list, and a web address. */
    public const TYPES = ['text', 'textarea', 'number', 'bool', 'select', 'url'];

    /** Set on each bot's page. The default. */
    public const SCOPE_BOT = 'bot';

    /** Set once on the plugin's page and shared by every bot, such as the API key of an outside service. */
    public const SCOPE_PLUGIN = 'plugin';

    /**
     * @param  string|array<string, string>  $label
     * @param  string|array<string, string>|null  $help
     * @param  string|array<string, string>|null  $placeholder
     * @param  array<array-key, string|array<string, string>>  $options
     */
    private function __construct(
        public string $key,
        public string $type,
        public bool $required,
        public bool $secret,
        public mixed $default,
        public string $scope,
        private string|array $label,
        private string|array|null $help,
        private string|array|null $placeholder,
        private array $options,
    ) {}

    /**
     * The fields a plugin declares. A field that is not valid is left out, so the panel stays usable with a plugin
     * installed before a rule existed. With $strict, as in plugin:verify, one bad field refuses the whole list.
     *
     * @param  array<mixed>  $declared
     * @return list<self>
     *
     * @throws InvalidArgumentException when $strict and a field is not valid
     */
    public static function listFrom(array $declared, bool $strict = false): array
    {
        $fields = [];
        $position = 0;

        foreach ($declared as $field) {
            $position++;

            try {
                $parsed = self::fromArray(is_array($field) ? $field : throw new InvalidArgumentException('is not an array'));

                if (isset($fields[$parsed->key])) {
                    throw new InvalidArgumentException('repeats a key used by an earlier setting');
                }

                $fields[$parsed->key] = $parsed;
            } catch (InvalidArgumentException $e) {
                if ($strict) {
                    $name = is_array($field) && is_string($field['key'] ?? null) ? '"'.$field['key'].'"' : '#'.$position;

                    throw new InvalidArgumentException(sprintf('Setting %s %s.', $name, $e->getMessage()));
                }
            }
        }

        return array_values($fields);
    }

    /**
     * @param  array<mixed>  $field
     *
     * @throws InvalidArgumentException with the reason, when the declaration is not valid
     */
    public static function fromArray(array $field): self
    {
        $key = $field['key'] ?? null;

        if (! is_string($key) || preg_match('/^[a-z][a-z0-9_]{0,39}$/', $key) !== 1) {
            throw new InvalidArgumentException('needs a key of lowercase letters, digits, and underscores, starting with a letter');
        }

        $type = $field['type'] ?? 'text';

        if (! is_string($type) || ! in_array($type, self::TYPES, true)) {
            throw new InvalidArgumentException('has an unknown type; use one of '.implode(', ', self::TYPES));
        }

        $scope = $field['scope'] ?? self::SCOPE_BOT;

        if ($scope !== self::SCOPE_BOT && $scope !== self::SCOPE_PLUGIN) {
            throw new InvalidArgumentException('has a scope other than "bot" or "plugin"');
        }

        $label = $field['label'] ?? null;

        if (! self::isText($label)) {
            throw new InvalidArgumentException('needs a label: a string, or one string per language');
        }

        $help = $field['help'] ?? null;
        $placeholder = $field['placeholder'] ?? null;

        if (($help !== null && ! self::isText($help)) || ($placeholder !== null && ! self::isText($placeholder))) {
            throw new InvalidArgumentException('has a help text or a placeholder that is not a string, or one string per language');
        }

        $secret = ($field['secret'] ?? false) === true;

        if ($secret && $type !== 'text') {
            throw new InvalidArgumentException('is secret, which only a text field can be');
        }

        $options = [];

        if ($type === 'select') {
            $declared = $field['options'] ?? null;

            if (! is_array($declared) || $declared === []) {
                throw new InvalidArgumentException('is a select field without options');
            }

            foreach ($declared as $value => $optionLabel) {
                if (! self::isText($optionLabel)) {
                    throw new InvalidArgumentException('has an option without a label');
                }

                $options[$value] = $optionLabel;
            }
        }

        return new self(
            key: $key,
            type: $type,
            required: ($field['required'] ?? false) === true,
            secret: $secret,
            default: $field['default'] ?? null,
            scope: $scope,
            label: $label,
            help: $help,
            placeholder: $placeholder,
            options: $options,
        );
    }

    public function label(): string
    {
        return self::localized($this->label) ?? $this->key;
    }

    public function help(): ?string
    {
        return self::localized($this->help);
    }

    public function placeholder(): ?string
    {
        return self::localized($this->placeholder);
    }

    /**
     * The choices of a select field, each with its label in the panel's language.
     *
     * @return array<string, string>
     */
    public function options(): array
    {
        $labels = [];

        foreach ($this->options as $value => $label) {
            $labels[(string) $value] = self::localized($label) ?? (string) $value;
        }

        return $labels;
    }

    /**
     * The value from the form, in the type the plugin reads back. A choice that is not in the list is dropped.
     */
    public function cast(mixed $raw): mixed
    {
        return match ($this->type) {
            'number' => is_numeric($raw) ? 0 + $raw : null,
            'bool' => filter_var($raw, FILTER_VALIDATE_BOOLEAN),
            'select' => is_scalar($raw) && array_key_exists((string) $raw, $this->options()) ? (string) $raw : null,
            default => is_scalar($raw) ? trim((string) $raw) : '',
        };
    }

    /**
     * Whether a value counts as filled in. An off switch is a value; an empty text is not.
     */
    public static function isFilled(mixed $value): bool
    {
        return $value !== null && $value !== '';
    }

    /**
     * @phpstan-assert-if-true string|array<string, string> $value
     */
    private static function isText(mixed $value): bool
    {
        if (is_string($value)) {
            return trim($value) !== '';
        }

        if (! is_array($value) || $value === []) {
            return false;
        }

        foreach ($value as $locale => $text) {
            if (! is_string($locale) || ! is_string($text) || trim($text) === '') {
                return false;
            }
        }

        return true;
    }

    /**
     * The text in the panel's language, then in the fallback language, then English, then the first one given.
     *
     * @param  string|array<string, string>|null  $text
     */
    private static function localized(string|array|null $text): ?string
    {
        if ($text === null || is_string($text)) {
            return $text;
        }

        foreach ([app()->getLocale(), config()->string('app.fallback_locale', 'en'), 'en'] as $locale) {
            if (isset($text[$locale])) {
                return $text[$locale];
            }
        }

        $first = reset($text);

        return $first === false ? null : $first;
    }
}
