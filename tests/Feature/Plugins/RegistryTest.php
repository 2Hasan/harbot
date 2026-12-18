<?php

use App\Models\Plugin;
use App\Plugins\PluginException;
use App\Plugins\PluginManifest;
use App\Plugins\PluginRegistry;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Writes a plugin folder with the given manifest, for the rules that must refuse it.
 *
 * @param  array<string, mixed>  $manifest
 */
function registryFolder(array $manifest, bool $withMainFile = true): string
{
    $root = storage_path('framework/testing/plugins-'.strtolower(Str::random(10)));
    $slug = is_string($manifest['slug'] ?? null) ? $manifest['slug'] : 'broken';
    $main = is_string($manifest['main'] ?? null) ? $manifest['main'] : 'Main';
    $directory = $root.DIRECTORY_SEPARATOR.$slug;

    mkdir($directory.DIRECTORY_SEPARATOR.'src', 0777, true);
    file_put_contents($directory.DIRECTORY_SEPARATOR.'plugin.json', json_encode($manifest, JSON_THROW_ON_ERROR));

    if ($withMainFile) {
        file_put_contents($directory.DIRECTORY_SEPARATOR.'src'.DIRECTORY_SEPARATOR.$main.'.php', '<?php');
    }

    return $directory;
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function registryManifest(array $overrides = []): array
{
    return array_merge([
        'name' => 'اختبار',
        'slug' => 'testone',
        'description' => 'وصف',
        'version' => '1.0.0',
        'requires' => '^1.0',
        'namespace' => 'Plugins\\Testone\\',
        'main' => 'TestonePlugin',
        'commands' => ['go' => 'يعمل'],
    ], $overrides);
}

it('finds the example plugin and reads its manifest', function () {
    usePlugins(['example']);

    $manifest = app(PluginRegistry::class)->manifest('example');

    expect($manifest)->not->toBeNull()
        ->and($manifest?->name)->toBe('مثال')
        ->and($manifest?->commandNames())->toBe(['ping', 'echo', 'ask', 'button']);
});

it('loads the plugin class through its autoloader', function () {
    usePlugins(['example']);

    $manifest = app(PluginRegistry::class)->manifest('example');
    assert($manifest instanceof PluginManifest);

    expect(app(PluginRegistry::class)->instantiate($manifest)::class)->toBe('Plugins\\Example\\ExamplePlugin');
});

it('caches the manifests as plain values, which a store that refuses objects reads back whole', function () {
    usePlugins(['example']);

    $manifest = app(PluginRegistry::class)->manifest('example');
    $stored = Cache::get('plugins.manifests');

    // Redis unserializes with cache.serializable_classes = false: an object would come back as __PHP_Incomplete_Class.
    expect(unserialize(serialize($stored), ['allowed_classes' => false]))->toBe($stored)
        ->and(app(PluginRegistry::class)->manifest('example'))->toEqual($manifest);
});

it('reads the folders again when the cached list is in another shape', function () {
    usePlugins(['example']);
    Cache::forever('plugins.manifests', ['example' => 'left by an older version']);

    expect(app(PluginRegistry::class)->manifest('example')?->name)->toBe('مثال');
});

it('turns a manifest into plain values and back unchanged', function () {
    usePlugins(['example']);

    $manifest = app(PluginRegistry::class)->manifest('example');
    assert($manifest instanceof PluginManifest);

    expect(PluginManifest::fromArray($manifest->toArray()))->toEqual($manifest)
        ->and(PluginManifest::fromArray(['slug' => 'x']))->toBeNull();
});

it('keeps the plugins table in step with the folder', function () {
    usePlugins(['example']);

    app(PluginRegistry::class)->sync();

    expect(Plugin::query()->where('slug', 'example')->value('version'))->toBe('1.0.0');
});

it('leaves out a plugin whose folder breaks the rules', function () {
    $directory = registryFolder(
        registryManifest(['slug' => 'brokenpl', 'namespace' => 'Plugins\\Brokenpl\\', 'main' => 'BrokenplPlugin']),
        withMainFile: false,
    );

    config(['plugins.path' => dirname($directory)]);
    app(PluginRegistry::class)->forget();

    expect(app(PluginRegistry::class)->manifests())->not->toHaveKey('brokenpl');
});

it('accepts a manifest that follows every rule', function () {
    $directory = registryFolder(registryManifest());

    expect(PluginManifest::load($directory)->slug)->toBe('testone');
});

it('refuses a slug with capital letters', function () {
    $directory = registryFolder(registryManifest(['slug' => 'TestOne']));

    expect(fn () => PluginManifest::load($directory))->toThrow(PluginException::class, 'slug');
});

it('refuses a namespace that does not match the slug', function () {
    $directory = registryFolder(registryManifest(['namespace' => 'App\\Testone\\']));

    expect(fn () => PluginManifest::load($directory))->toThrow(PluginException::class, 'namespace');
});

it('refuses a command that belongs to the system', function () {
    $directory = registryFolder(registryManifest(['commands' => ['help' => 'مساعدة']]));

    expect(fn () => PluginManifest::load($directory))->toThrow(PluginException::class, '/help');
});

it('refuses a plugin whose main class file is missing', function () {
    $directory = registryFolder(registryManifest(), withMainFile: false);

    expect(fn () => PluginManifest::load($directory))->toThrow(PluginException::class, 'main');
});

it('does not take the folder of built packages for a broken plugin', function () {
    $root = storage_path('framework/testing/plugins-'.strtolower(Str::random(10)));
    mkdir($root.DIRECTORY_SEPARATOR.'builds', 0777, true);
    config(['plugins.path' => $root]);
    $log = Log::spy();

    $registry = app(PluginRegistry::class);
    $registry->forget();

    expect($registry->manifests())->toBe([]);
    $log->shouldNotHaveReceived('warning');
});
