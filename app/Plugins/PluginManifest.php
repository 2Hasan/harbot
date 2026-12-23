<?php

declare(strict_types=1);

namespace App\Plugins;

use Composer\Semver\Semver;
use Illuminate\Support\Str;
use Throwable;

/**
 * A plugin's plugin.json, read and checked (§4). The checks here are the ones the runtime depends on.
 * The upload checks (archive limits, path safety, duplicates) are in the packager.
 */
final readonly class PluginManifest
{
    /**
     * @param  array<string, string>  $commands  Command name (without the slash) => Arabic description.
     */
    public function __construct(
        public string $slug,
        public string $name,
        public string $description,
        public string $version,
        public string $requires,
        public string $namespace,
        public string $main,
        public string $path,
        public array $commands,
        public bool $defaultEnabled = false,
    ) {}

    /**
     * The manifest as plain values, for the cache.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'slug' => $this->slug,
            'name' => $this->name,
            'description' => $this->description,
            'version' => $this->version,
            'requires' => $this->requires,
            'namespace' => $this->namespace,
            'main' => $this->main,
            'path' => $this->path,
            'commands' => $this->commands,
            'default_enabled' => $this->defaultEnabled,
        ];
    }

    /**
     * A manifest from toArray(), or null when the values are not in that shape.
     *
     * @param  array<array-key, mixed>  $data
     */
    public static function fromArray(array $data): ?self
    {
        $slug = $data['slug'] ?? null;
        $name = $data['name'] ?? null;
        $description = $data['description'] ?? null;
        $version = $data['version'] ?? null;
        $requires = $data['requires'] ?? null;
        $namespace = $data['namespace'] ?? null;
        $main = $data['main'] ?? null;
        $path = $data['path'] ?? null;
        $commands = $data['commands'] ?? null;

        if (! is_string($slug) || ! is_string($name) || ! is_string($description) || ! is_string($version)
            || ! is_string($requires) || ! is_string($namespace) || ! is_string($main) || ! is_string($path)
            || ! is_array($commands)) {
            return null;
        }

        $declared = [];

        foreach ($commands as $command => $commandDescription) {
            if (! is_string($command) || ! is_string($commandDescription)) {
                return null;
            }

            $declared[$command] = $commandDescription;
        }

        return new self(
            slug: $slug,
            name: $name,
            description: $description,
            version: $version,
            requires: $requires,
            namespace: $namespace,
            main: $main,
            path: $path,
            commands: $declared,
            defaultEnabled: ($data['default_enabled'] ?? false) === true,
        );
    }

    public function className(): string
    {
        return $this->namespace.$this->main;
    }

    /**
     * @return list<string>
     */
    public function commandNames(): array
    {
        return array_keys($this->commands);
    }

    /**
     * @throws PluginException when the folder does not hold a valid plugin
     */
    public static function load(string $directory): self
    {
        $file = $directory.DIRECTORY_SEPARATOR.'plugin.json';

        if (! is_file($file)) {
            throw PluginException::invalidManifest($directory, 'plugin.json is missing');
        }

        $json = json_decode((string) file_get_contents($file), true);

        if (! is_array($json)) {
            throw PluginException::invalidManifest($directory, 'plugin.json is not a JSON object');
        }

        $slug = self::text($json, 'slug', $directory);

        if (preg_match('/^[a-z][a-z0-9]{1,29}$/', $slug) !== 1) {
            throw PluginException::invalidManifest($directory, 'slug must be 2 to 30 lowercase letters and digits, starting with a letter');
        }

        if (in_array($slug, config()->array('plugins.reserved_slugs', []), true)) {
            throw PluginException::invalidManifest($directory, sprintf('slug "%s" is reserved', $slug));
        }

        $name = self::text($json, 'name', $directory);
        $description = self::text($json, 'description', $directory);
        $version = self::text($json, 'version', $directory);

        if (mb_strlen($name) > 100 || mb_strlen($description) > 500) {
            throw PluginException::invalidManifest($directory, 'name or description is too long');
        }

        if (preg_match('/^\d+\.\d+\.\d+$/', $version) !== 1) {
            throw PluginException::invalidManifest($directory, 'version must be semver, such as 1.0.0');
        }

        $requires = self::text($json, 'requires', $directory);

        try {
            $satisfied = Semver::satisfies(config()->string('platform.version'), $requires);
        } catch (Throwable) {
            throw PluginException::invalidManifest($directory, sprintf('requires "%s" is not a valid version constraint', $requires));
        }

        if (! $satisfied) {
            throw PluginException::invalidManifest($directory, sprintf('requires "%s", which this platform version does not satisfy', $requires));
        }

        // The namespace must match the slug, so two plugins can never share one (§4).
        $namespace = self::text($json, 'namespace', $directory);

        if ($namespace !== 'Plugins\\'.Str::studly($slug).'\\') {
            throw PluginException::invalidManifest($directory, sprintf('namespace must be Plugins\\%s\\', Str::studly($slug)));
        }

        $main = self::text($json, 'main', $directory);

        if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $main) !== 1 || ! is_file($directory.'/src/'.$main.'.php')) {
            throw PluginException::invalidManifest($directory, sprintf('src/%s.php is missing or the main class name is invalid', $main));
        }

        $commands = $json['commands'] ?? [];

        if (! is_array($commands)) {
            throw PluginException::invalidManifest($directory, 'commands must be an object');
        }

        $declared = [];

        foreach ($commands as $command => $commandDescription) {
            if (! is_string($command) || preg_match('/^[a-z0-9_]{1,32}$/', $command) !== 1) {
                throw PluginException::invalidManifest($directory, 'each command name must be 1 to 32 lowercase letters, digits, or underscores');
            }

            if (in_array($command, config()->array('plugins.reserved_commands', []), true)) {
                throw PluginException::reservedCommand($command);
            }

            if (! is_string($commandDescription) || mb_strlen($commandDescription) < 1 || mb_strlen($commandDescription) > 256) {
                throw PluginException::invalidManifest($directory, sprintf('the description of /%s must be 1 to 256 characters', $command));
            }

            $declared[$command] = $commandDescription;
        }

        $defaultEnabled = ($json['default_enabled'] ?? false) === true;

        return new self(
            slug: $slug,
            name: $name,
            description: $description,
            version: $version,
            requires: $requires,
            namespace: $namespace,
            main: $main,
            path: $directory,
            commands: $declared,
            defaultEnabled: $defaultEnabled,
        );
    }

    /**
     * @param  array<array-key, mixed>  $json
     */
    private static function text(array $json, string $key, string $directory): string
    {
        $value = $json[$key] ?? null;

        if (! is_string($value) || trim($value) === '') {
            throw PluginException::invalidManifest($directory, sprintf('%s is required', $key));
        }

        return trim($value);
    }
}
