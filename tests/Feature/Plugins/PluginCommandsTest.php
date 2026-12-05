<?php

use App\Plugins\PluginManifest;
use Illuminate\Support\Str;
use Illuminate\Testing\PendingCommand;

/**
 * Points the plugin folder at an empty temporary root and returns it.
 */
function emptyPluginRoot(): string
{
    $root = storage_path('framework/testing/plugins-'.strtolower(Str::random(10)));
    config(['plugins.path' => $root]);

    return $root;
}

it('creates a plugin skeleton that passes the manifest rules', function () {
    $root = emptyPluginRoot();

    $pending = $this->artisan('plugin:make', ['slug' => 'mytest', '--name' => 'اختباري']);
    assert($pending instanceof PendingCommand);

    expect($pending->execute())->toBe(0);

    $manifest = PluginManifest::load($root.DIRECTORY_SEPARATOR.'mytest');

    expect($manifest->slug)->toBe('mytest')
        ->and($manifest->name)->toBe('اختباري')
        ->and($manifest->commandNames())->toBe(['ping']);
});

it('refuses to create a plugin into a folder that already exists', function () {
    $root = emptyPluginRoot();
    mkdir($root.DIRECTORY_SEPARATOR.'mytest', 0777, true);

    $pending = $this->artisan('plugin:make', ['slug' => 'mytest']);
    assert($pending instanceof PendingCommand);

    expect($pending->execute())->toBe(1);
});

it('refuses a slug that is reserved for the system', function () {
    emptyPluginRoot();

    $pending = $this->artisan('plugin:make', ['slug' => 'src']);
    assert($pending instanceof PendingCommand);

    expect($pending->execute())->toBe(1);
});

it('packages a plugin into a ZIP with its files at the root of the archive', function () {
    emptyPluginRoot();

    $make = $this->artisan('plugin:make', ['slug' => 'mytest']);
    assert($make instanceof PendingCommand);
    $make->execute();

    $build = $this->artisan('plugin:build', ['slug' => 'mytest']);
    assert($build instanceof PendingCommand);

    expect($build->execute())->toBe(0);

    $path = storage_path('plugins'.DIRECTORY_SEPARATOR.'builds'.DIRECTORY_SEPARATOR.'mytest-1.0.0.zip');
    $zip = new ZipArchive;

    expect($zip->open($path))->toBeTrue();

    $names = [];

    for ($i = 0; $i < $zip->numFiles; $i++) {
        $names[] = (string) $zip->getNameIndex($i);
    }

    $zip->close();
    unlink($path);

    expect($names)->toContain('plugin.json', 'src/MytestPlugin.php', 'README.md');
});
