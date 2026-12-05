<?php

use App\Plugins\PackageException;
use App\Plugins\PluginPackager;
use App\Plugins\PluginRegistry;
use Illuminate\Support\Facades\File;
use Tests\Support\PackageZip;

/**
 * Asserts that the package is refused with the given error key. An accepted package is removed again.
 */
function refusedWith(string $zip, string $key, bool $update = false): void
{
    $error = null;

    try {
        $manifest = app(PluginPackager::class)->prepare($zip, $update);
        File::deleteDirectory($manifest->path);
    } catch (PackageException $e) {
        $error = $e->key;
    }

    expect($error)->toBe($key);
}

/**
 * @param  array<string, mixed>  $manifestChanges
 * @param  array<string, string>  $extraFiles
 */
function examplePackage(string $prefix = '', array $manifestChanges = [], array $extraFiles = []): string
{
    return PackageZip::fromFolder(base_path('examples/plugins/example'), $prefix, $manifestChanges, $extraFiles);
}

beforeEach(function () {
    config(['plugins.restart_workers' => false]);
    usePlugins([]);
});

it('accepts a valid package with its files at the root of the archive', function () {
    $manifest = app(PluginPackager::class)->prepare(examplePackage(), false);

    expect($manifest->slug)->toBe('example')
        ->and(file_exists($manifest->path.'/plugin.json'))->toBeTrue();

    File::deleteDirectory($manifest->path);
});

it('accepts a package whose files sit in one folder, and never extracts operating-system clutter', function () {
    $zip = examplePackage('example/');

    $manifest = app(PluginPackager::class)->prepare($zip, false);

    expect(file_exists($manifest->path.'/plugin.json'))->toBeTrue()
        ->and(file_exists($manifest->path.'/src/ExamplePlugin.php'))->toBeTrue();

    File::deleteDirectory($manifest->path);
});

it('skips __MACOSX, .DS_Store and Thumbs.db without an error', function () {
    $zip = examplePackage('', [], [
        '__MACOSX/example/._plugin.json' => 'x',
        '.DS_Store' => 'x',
        'Thumbs.db' => 'x',
    ]);

    $manifest = app(PluginPackager::class)->prepare($zip, false);

    expect(file_exists($manifest->path.'/.DS_Store'))->toBeFalse()
        ->and(file_exists($manifest->path.'/Thumbs.db'))->toBeFalse()
        ->and(is_dir($manifest->path.'/__MACOSX'))->toBeFalse();

    File::deleteDirectory($manifest->path);
});

it('refuses a name that climbs out of the folder', function () {
    refusedWith(PackageZip::make(['../evil.php' => '<?php', 'plugin.json' => '{}']), 'unsafe_path');
});

it('refuses an absolute path', function () {
    refusedWith(PackageZip::make(['/etc/evil.php' => '<?php', 'plugin.json' => '{}']), 'unsafe_path');
});

it('refuses a path with a backslash', function () {
    refusedWith(PackageZip::make(['src\\evil.php' => '<?php', 'plugin.json' => '{}']), 'unsafe_path');
});

it('refuses a path with a Windows drive prefix', function () {
    refusedWith(PackageZip::make(['C:/evil.php' => '<?php', 'plugin.json' => '{}']), 'unsafe_path');
});

it('refuses a symbolic link', function () {
    refusedWith(PackageZip::make(['plugin.json' => '{}', 'src/real.php' => '<?php'], ['src/link.php']), 'symlink');
});

it('refuses any file that is not php, json or md', function () {
    refusedWith(PackageZip::make(['plugin.json' => '{}', 'src/evil.phar' => 'x']), 'forbidden_extension');
    refusedWith(PackageZip::make(['plugin.json' => '{}', '.htaccess' => 'x']), 'forbidden_extension');
});

it('refuses an archive with more entries than allowed', function () {
    config(['plugins.max_entries' => 2]);

    refusedWith(PackageZip::make(['plugin.json' => '{}', 'src/a.php' => '<?php', 'src/b.php' => '<?php']), 'too_many_entries');
});

it('refuses an archive that expands beyond the size limit', function () {
    config(['plugins.max_uncompressed_bytes' => 1000]);

    refusedWith(PackageZip::make(['plugin.json' => '{}', 'src/big.php' => random_bytes(2000)]), 'too_large');
});

it('refuses a file whose compression ratio is implausible', function () {
    refusedWith(PackageZip::make(['plugin.json' => '{}', 'src/zeros.php' => str_repeat('a', 200000)]), 'compression_ratio');
});

it('refuses a package without a plugin.json', function () {
    refusedWith(PackageZip::make(['src/ExamplePlugin.php' => '<?php']), 'no_manifest');
});

it('refuses a manifest that breaks the rules, and leaves no staged files behind', function () {
    refusedWith(examplePackage('', ['slug' => 'Bad']), 'manifest_invalid');

    expect(glob(config()->string('plugins.path').'/.staging/*') ?: [])->toBe([]);
});

it('refuses a plugin that requires a newer platform than this one', function () {
    refusedWith(examplePackage('', ['requires' => '^2.0']), 'manifest_invalid');
});

it('refuses a plugin whose command another installed plugin already owns', function () {
    $owner = app(PluginPackager::class)->prepare(examplePackage(), false);
    File::moveDirectory($owner->path, config()->string('plugins.path').'/example');
    app(PluginRegistry::class)->forget();

    refusedWith(PackageZip::fromFolder(base_path('tests/Fixtures/plugins/dupping')), 'command_taken');
});

it('refuses to install a plugin that is already installed', function () {
    $owner = app(PluginPackager::class)->prepare(examplePackage(), false);
    File::moveDirectory($owner->path, config()->string('plugins.path').'/example');
    app(PluginRegistry::class)->forget();

    refusedWith(examplePackage(), 'already_installed');
});

it('refuses an update to a version that is not higher', function () {
    $owner = app(PluginPackager::class)->prepare(examplePackage(), false);
    File::moveDirectory($owner->path, config()->string('plugins.path').'/example');
    app(PluginRegistry::class)->forget();

    refusedWith(examplePackage(), 'not_newer', update: true);
});

it('refuses to update a plugin that is not installed', function () {
    refusedWith(examplePackage(), 'not_installed', update: true);
});

it('refuses a file that is named like a ZIP but is not one', function () {
    $path = storage_path('framework/testing/packages/fake-'.uniqid().'.zip');
    File::ensureDirectoryExists(dirname($path));
    file_put_contents($path, 'this is not a zip archive');

    refusedWith($path, 'not_zip');
});
