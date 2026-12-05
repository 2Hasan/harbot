<?php

use App\Enums\BotStatus;
use App\Models\Plugin;
use App\Models\PluginAssignment;
use App\Plugins\PackageException;
use App\Plugins\PluginInstaller;
use App\Plugins\PluginRegistry;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\PackageZip;

/**
 * A package for a plugin from examples/plugins or tests/Fixtures/plugins.
 *
 * @param  array<string, mixed>  $manifestChanges
 * @param  array<string, string>  $extraFiles
 */
function installerPackage(string $slug, array $manifestChanges = [], array $extraFiles = []): string
{
    $folder = is_dir(base_path('examples/plugins/'.$slug))
        ? base_path('examples/plugins/'.$slug)
        : base_path('tests/Fixtures/plugins/'.$slug);

    return PackageZip::fromFolder($folder, '', $manifestChanges, $extraFiles);
}

function installedFolder(string $slug): string
{
    return config()->string('plugins.path').DIRECTORY_SEPARATOR.$slug;
}

/**
 * The version written in an installed plugin's plugin.json, or null when it cannot be read.
 */
function installedVersion(string $slug): ?string
{
    $manifest = json_decode((string) file_get_contents(installedFolder($slug).'/plugin.json'), true);
    $version = is_array($manifest) ? ($manifest['version'] ?? null) : null;

    return is_string($version) ? $version : null;
}

/**
 * Installs and returns the plugin. A failure is returned as its error key, or null.
 */
function installOutcome(string $zip, bool $update = false): ?string
{
    try {
        $installer = app(PluginInstaller::class);

        if ($update) {
            $installer->update($zip);
        } else {
            $installer->install($zip);
        }
    } catch (PackageException $e) {
        return $e->key;
    }

    return null;
}

beforeEach(function () {
    config(['plugins.restart_workers' => false]);
    usePlugins([]);
});

it('installs a valid plugin and records it in the audit log', function () {
    $plugin = app(PluginInstaller::class)->install(installerPackage('example'));

    expect($plugin->slug)->toBe('example')
        ->and($plugin->status)->toBe('installed')
        ->and($plugin->version)->toBe('1.0.0')
        ->and(is_dir(installedFolder('example')))->toBeTrue()
        ->and(app(PluginRegistry::class)->manifest('example'))->not->toBeNull()
        ->and(DB::table('audit_logs')->where('action', 'plugin.installed')->exists())->toBeTrue();
});

it('creates the plugin tables under its prefix and tracks the migration that created them', function () {
    $plugin = app(PluginInstaller::class)->install(installerPackage('withmigration'));

    expect(Schema::hasTable('plugin_withmigration_messages'))->toBeTrue()
        ->and(DB::table('plugin_migrations')->where('plugin_id', $plugin->id)->count())->toBe(1);
});

it('refuses a table without the plugin prefix, and marks the plugin broken', function () {
    expect(installOutcome(installerPackage('unprefixed')))->toBe('unprefixed_table');

    $plugin = Plugin::query()->where('slug', 'unprefixed')->firstOrFail();

    expect($plugin->status)->toBe('broken')
        ->and($plugin->broken_reason)->not->toBeNull()
        ->and(Schema::hasTable('contacts_log'))->toBeFalse()
        ->and(is_dir(installedFolder('unprefixed')))->toBeTrue();
});

it('rolls back a failing migration, removes the plugin files, and forgets the plugin', function () {
    expect(installOutcome(installerPackage('failmigration')))->toBe('migration_failed');

    expect(Schema::hasTable('plugin_failmigration_first'))->toBeFalse()
        ->and(is_dir(installedFolder('failmigration')))->toBeFalse()
        ->and(Plugin::query()->where('slug', 'failmigration')->exists())->toBeFalse();
});

it('refuses a plugin whose main file does not parse, before anything is installed', function () {
    expect(installOutcome(installerPackage('badsyntax')))->toBe('verification_failed');

    expect(is_dir(installedFolder('badsyntax')))->toBeFalse()
        ->and(Plugin::query()->where('slug', 'badsyntax')->exists())->toBeFalse();
});

it('refuses a plugin whose commands() do not match its plugin.json', function () {
    expect(installOutcome(installerPackage('badcommands')))->toBe('verification_failed');

    expect(is_dir(installedFolder('badcommands')))->toBeFalse();
});

it('keeps the tables on uninstall unless asked to drop them', function () {
    app(PluginInstaller::class)->install(installerPackage('withmigration'));

    app(PluginInstaller::class)->uninstall('withmigration', dropData: false);

    expect(is_dir(installedFolder('withmigration')))->toBeFalse()
        ->and(Schema::hasTable('plugin_withmigration_messages'))->toBeTrue()
        ->and(Plugin::query()->where('slug', 'withmigration')->value('status'))->toBe('removed');
});

it('drops the tables and the plugin record when uninstall is asked to drop the data', function () {
    app(PluginInstaller::class)->install(installerPackage('withmigration'));

    app(PluginInstaller::class)->uninstall('withmigration', dropData: true);

    expect(Schema::hasTable('plugin_withmigration_messages'))->toBeFalse()
        ->and(Plugin::query()->where('slug', 'withmigration')->exists())->toBeFalse();
});

it('reinstalls a removed plugin without running its migrations a second time', function () {
    app(PluginInstaller::class)->install(installerPackage('withmigration'));
    app(PluginInstaller::class)->uninstall('withmigration', dropData: false);

    $plugin = app(PluginInstaller::class)->install(installerPackage('withmigration'));

    expect($plugin->status)->toBe('installed')
        ->and(DB::table('plugin_migrations')->where('plugin_id', $plugin->id)->count())->toBe(1)
        ->and(Schema::hasTable('plugin_withmigration_messages'))->toBeTrue();
});

it('disables the plugin on every bot when it is uninstalled', function () {
    $bot = makeBot(['status' => BotStatus::Paused]);
    app(PluginInstaller::class)->install(installerPackage('withmigration'));
    enablePlugin($bot, 'withmigration');

    app(PluginInstaller::class)->uninstall('withmigration', dropData: false);

    $assignment = PluginAssignment::query()->where('bot_id', $bot->id)->firstOrFail();

    expect($assignment->enabled)->toBeFalse();
});

it('updates to a higher version and keeps the migrations that already ran', function () {
    app(PluginInstaller::class)->install(installerPackage('withmigration'));

    $plugin = app(PluginInstaller::class)->update(installerPackage('withmigration', ['version' => '1.1.0']));

    expect($plugin->version)->toBe('1.1.0')
        ->and(installedVersion('withmigration'))->toBe('1.1.0')
        ->and(Schema::hasTable('plugin_withmigration_messages'))->toBeTrue()
        ->and(DB::table('plugin_migrations')->where('plugin_id', $plugin->id)->count())->toBe(1)
        ->and(glob(config()->string('plugins.path').'/.backups/*') ?: [])->toBe([]);
});

it('puts the previous version back when an update fails', function () {
    app(PluginInstaller::class)->install(installerPackage('withmigration'));

    $failing = [
        'src/migrations/2026_02_01_000000_fail.php' => <<<'PHP'
        <?php

        use Illuminate\Database\Migrations\Migration;

        return new class extends Migration
        {
            public function up(): void
            {
                throw new RuntimeException('deliberate update failure');
            }

            public function down(): void {}
        };

        PHP,
    ];

    $zip = installerPackage('withmigration', ['version' => '1.1.0'], $failing);

    expect(installOutcome($zip, update: true))->toBe('migration_failed');

    $plugin = Plugin::query()->where('slug', 'withmigration')->firstOrFail();
    expect($plugin->version)->toBe('1.0.0')
        ->and($plugin->status)->toBe('installed')
        ->and(installedVersion('withmigration'))->toBe('1.0.0')
        ->and(Schema::hasTable('plugin_withmigration_messages'))->toBeTrue();
});
