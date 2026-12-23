<?php

declare(strict_types=1);

namespace App\Plugins;

use App\Models\Plugin;
use App\Plugins\Contracts\BotPlugin;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Finds the installed plugins, keeps the list cached, loads their classes, and sets up their autoloaders (§4).
 */
final class PluginRegistry
{
    // Version 2 holds plain arrays. Version 1 held objects, which the cache can no longer read back.
    private const CACHE_KEY = 'plugins.manifests.v2';

    /** Where plugin:build writes its packages. It sits beside the plugins, and it is not one. */
    private const BUILDS_FOLDER = 'builds';

    /** @var array<string, BotPlugin> */
    private array $instances = [];

    /** @var array<string, true> */
    private static array $autoloaded = [];

    /**
     * @return array<string, PluginManifest> Valid plugins keyed by slug.
     */
    public function manifests(): array
    {
        // Plain arrays, not objects: the cache unserializes no PHP classes, so an object would come back broken and stop
        // every request from booting (config/cache.php, serializable_classes).
        $cached = Cache::rememberForever(self::CACHE_KEY, fn (): array => array_map(
            fn (PluginManifest $manifest): array => $manifest->toArray(),
            $this->scan(),
        ));

        return array_map(fn (array $data): PluginManifest => PluginManifest::fromArray($data), $cached);
    }

    public function manifest(string $slug): ?PluginManifest
    {
        return $this->manifests()[$slug] ?? null;
    }

    /**
     * The plugin's README.md, or null when it has none (§4, the plugin page).
     */
    public function readme(string $slug): ?string
    {
        $manifest = $this->manifest($slug);
        $file = $manifest === null ? null : $manifest->path.DIRECTORY_SEPARATOR.'README.md';

        if ($file === null || ! is_file($file)) {
            return null;
        }

        return (string) file_get_contents($file);
    }

    /**
     * Drops the cached list after a plugin changes on disk, and the loaded instances with it.
     */
    public function forget(): void
    {
        Cache::forget(self::CACHE_KEY);
        $this->instances = [];
    }

    /**
     * Registers a PSR-4 autoloader for each installed plugin namespace (§4, runtime loading).
     */
    public function registerAutoloaders(): void
    {
        foreach ($this->manifests() as $manifest) {
            $this->autoload($manifest);
        }
    }

    /**
     * Registers the autoloader of one plugin's namespace. A namespace is registered once per process.
     */
    public function autoload(PluginManifest $manifest): void
    {
        // Keyed by folder, not by namespace: verifying an update must load the new folder, not the installed one.
        if (isset(self::$autoloaded[$manifest->path])) {
            return;
        }

        self::$autoloaded[$manifest->path] = true;

        $namespace = $manifest->namespace;
        $source = $manifest->path.DIRECTORY_SEPARATOR.'src';

        // Prepended, so this folder is searched before any autoloader registered earlier for the same namespace.
        spl_autoload_register(function (string $class) use ($namespace, $source): void {
            if (! str_starts_with($class, $namespace)) {
                return;
            }

            $file = $source.DIRECTORY_SEPARATOR.str_replace('\\', DIRECTORY_SEPARATOR, substr($class, strlen($namespace))).'.php';

            if (is_file($file)) {
                require $file;
            }
        }, true, true);
    }

    /**
     * Loads the plugin's main class. It must exist and implement BotPlugin.
     *
     * @throws PluginException
     */
    public function instantiate(PluginManifest $manifest): BotPlugin
    {
        if (isset($this->instances[$manifest->slug])) {
            return $this->instances[$manifest->slug];
        }

        $this->autoload($manifest);

        $class = $manifest->className();

        if (! class_exists($class)) {
            throw PluginException::invalidManifest($manifest->path, sprintf('class %s was not found', $class));
        }

        if (! is_subclass_of($class, BotPlugin::class)) {
            throw PluginException::notAPlugin($class);
        }

        /** @var BotPlugin $instance */
        $instance = new $class;
        $this->instances[$manifest->slug] = $instance;

        return $instance;
    }

    /**
     * Records every discovered plugin in the plugins table, which the per-bot assignments point at.
     */
    public function sync(): void
    {
        foreach ($this->manifests() as $manifest) {
            Plugin::query()->updateOrCreate(
                ['slug' => $manifest->slug],
                [
                    'name' => $manifest->name,
                    'version' => $manifest->version,
                    'description' => $manifest->description,
                    'path' => $manifest->path,
                    'status' => 'installed',
                ],
            );
        }
    }

    /**
     * @return array<string, PluginManifest>
     */
    private function scan(): array
    {
        $root = config()->string('plugins.path');

        if (! is_dir($root)) {
            return [];
        }

        $manifests = [];

        foreach (glob(rtrim($root, '/\\').DIRECTORY_SEPARATOR.'*', GLOB_ONLYDIR) ?: [] as $directory) {
            if (basename($directory) === self::BUILDS_FOLDER) {
                continue;
            }

            try {
                $manifest = PluginManifest::load($directory);
            } catch (PluginException $e) {
                Log::warning($e->getMessage());

                continue;
            }

            $manifests[$manifest->slug] = $manifest;
        }

        ksort($manifests);

        return $manifests;
    }
}
