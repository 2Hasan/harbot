<?php

declare(strict_types=1);

namespace App\Plugins;

use App\Audit\AuditLogger;
use App\Bots\BotManager;
use App\Enums\AlertType;
use App\Models\Bot;
use App\Models\Plugin;
use App\Models\PluginAssignment;
use App\Operations\Alerts;
use App\Plugins\Contracts\HasLifecycle;
use App\Telegram\TelegramApiException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Installs, updates, and removes plugins (§4, installation, update, and removal).
 *
 * Every step that changes the disk or the database has a way back: a failed install leaves nothing behind,
 * a failed update puts the previous folder back, and a removal can undo the plugin's migrations.
 */
final class PluginInstaller
{
    public function __construct(
        private readonly PluginPackager $packager,
        private readonly PluginVerifier $verifier,
        private readonly PluginMigrator $migrator,
        private readonly PluginRegistry $registry,
        private readonly AuditLogger $audit,
        private readonly BotManager $bots,
        private readonly PluginAssignments $assignments,
        private readonly Alerts $alerts,
    ) {}

    /**
     * Installs a new plugin from a ZIP package.
     *
     * @throws PackageException
     */
    public function install(string $zipPath): Plugin
    {
        $staged = $this->stage($zipPath, update: false);
        $target = $this->folderOf($staged->slug);

        // A removed plugin keeps its row, so its tracked migrations and tables are found again.
        $previous = Plugin::query()->where('slug', $staged->slug)->first();

        File::moveDirectory($staged->path, $target);
        $this->forgetCompiled($target);

        $plugin = Plugin::query()->updateOrCreate(
            ['slug' => $staged->slug],
            [
                'name' => $staged->name,
                'version' => $staged->version,
                'description' => $staged->description,
                'path' => $target,
                'status' => 'installed',
                'broken_reason' => null,
            ],
        );

        try {
            $this->migrator->up($plugin, $target);
        } catch (PackageException $e) {
            if ($e->key === 'unprefixed_table') {
                // D-011: the plugin stays on disk, marked broken, so it can be inspected and removed.
                $plugin->update(['status' => 'broken', 'broken_reason' => $e->getMessage()]);
                $this->audit->record('plugin.broken', $plugin, ['reason' => $e->getMessage()]);
                $this->refresh();

                throw $e;
            }

            File::deleteDirectory($target);

            if ($previous === null) {
                $plugin->delete();
            } else {
                $plugin->update(['status' => $previous->status]);
            }

            $this->refresh();

            throw $e;
        }

        $this->refresh();
        $this->assignments->ensureForPlugin($plugin);
        $this->hook($staged->slug, 'installed');
        $this->audit->record('plugin.installed', $plugin, ['version' => $plugin->version]);
        $this->alerts->send(AlertType::PluginLifecycle, __('operations.alerts.plugin_installed', [
            'plugin' => $plugin->name,
            'version' => $plugin->version,
        ]));
        $this->restartWorkers();

        return $plugin;
    }

    /**
     * Replaces an installed plugin with a higher version. The old folder is kept until the new one migrates.
     *
     * @throws PackageException
     */
    public function update(string $zipPath): Plugin
    {
        $staged = $this->stage($zipPath, update: true);
        $plugin = Plugin::query()->where('slug', $staged->slug)->firstOrFail();
        $from = $plugin->version;
        $target = $this->folderOf($staged->slug);
        $backup = $this->backupDirectory().DIRECTORY_SEPARATOR.$staged->slug.'-'.$from.'-'.time();

        File::moveDirectory($target, $backup);
        File::moveDirectory($staged->path, $target);
        $this->forgetCompiled($target);
        $this->refresh();

        try {
            $this->migrator->up($plugin, $target);
        } catch (Throwable $e) {
            // The new migrations were rolled back with their transaction. Put the previous version back.
            File::deleteDirectory($target);
            File::moveDirectory($backup, $target);
            $this->forgetCompiled($target);
            $this->refresh();

            throw $e;
        }

        $plugin->update([
            'name' => $staged->name,
            'version' => $staged->version,
            'description' => $staged->description,
            'path' => $target,
            'status' => 'installed',
            'broken_reason' => null,
        ]);

        File::deleteDirectory($backup);
        $this->refresh();
        $this->hook($staged->slug, 'updated', $from);
        $this->syncBotsWith($plugin);
        $this->audit->record('plugin.updated', $plugin, ['from' => $from, 'to' => $plugin->version]);
        $this->alerts->send(AlertType::PluginLifecycle, __('operations.alerts.plugin_updated', [
            'plugin' => $plugin->name,
            'version' => $plugin->version,
        ]));
        $this->restartWorkers();

        return $plugin;
    }

    /**
     * Removes a plugin. It is disabled on every bot first. With $dropData, its tables and settings go too;
     * without it, they stay for a later reinstall.
     *
     * @throws PackageException
     */
    public function uninstall(string $slug, bool $dropData): void
    {
        $plugin = Plugin::query()->where('slug', $slug)->first();

        if ($plugin === null) {
            throw PackageException::because('not_installed');
        }

        $directory = $this->folderOf($slug);
        $affected = [];

        foreach (PluginAssignment::query()->where('plugin_id', $plugin->id)->where('enabled', true)->with('bot')->get() as $assignment) {
            $assignment->update(['enabled' => false]);

            if ($assignment->bot instanceof Bot) {
                $affected[] = $assignment->bot;
            }
        }

        $this->hook($slug, 'uninstalling');

        if ($dropData) {
            if (is_dir($directory)) {
                $this->migrator->down($plugin, $directory);
            }

            PluginAssignment::query()->where('plugin_id', $plugin->id)->delete();
            $plugin->delete();
        } else {
            $plugin->update(['status' => 'removed', 'broken_reason' => null]);
        }

        File::deleteDirectory($directory);
        $this->refresh();

        foreach ($affected as $bot) {
            $this->syncBot($bot);
        }

        $this->audit->record('plugin.uninstalled', null, ['slug' => $slug, 'data_dropped' => $dropData]);
        $this->alerts->send(AlertType::PluginLifecycle, __('operations.alerts.plugin_removed', ['plugin' => $slug]));
        $this->restartWorkers();
    }

    /**
     * Checks the package and verifies the staged plugin in a fresh process. A plugin that fails is removed again.
     */
    private function stage(string $zipPath, bool $update): PluginManifest
    {
        $manifest = $this->packager->prepare($zipPath, $update);

        try {
            $this->verifier->verify($manifest->path);
        } catch (PackageException $e) {
            File::deleteDirectory($manifest->path);

            throw $e;
        }

        return $manifest;
    }

    /**
     * Runs one lifecycle hook (§4). A hook that throws is logged and does not undo the install.
     */
    private function hook(string $slug, string $event, string $from = ''): void
    {
        $manifest = $this->registry->manifest($slug);

        if ($manifest === null) {
            return;
        }

        try {
            $plugin = $this->registry->instantiate($manifest);

            if (! $plugin instanceof HasLifecycle) {
                return;
            }

            match ($event) {
                'installed' => $plugin->installed(),
                'updated' => $plugin->updated($from),
                'uninstalling' => $plugin->uninstalling(),
                default => null,
            };
        } catch (Throwable $e) {
            Log::error(sprintf('Lifecycle hook %s of plugin %s failed: %s', $event, $slug, $e->getMessage()));
        }
    }

    private function syncBotsWith(Plugin $plugin): void
    {
        foreach (PluginAssignment::query()->where('plugin_id', $plugin->id)->where('enabled', true)->with('bot')->get() as $assignment) {
            if ($assignment->bot instanceof Bot) {
                $this->syncBot($assignment->bot);
            }
        }
    }

    /**
     * The bot's menu and webhook are set again, so its command list matches what is now installed (§4).
     */
    private function syncBot(Bot $bot): void
    {
        try {
            $this->bots->syncWebhook($bot);
        } catch (TelegramApiException $e) {
            Log::warning(sprintf('Bot %d could not be synced after a plugin change: %s', $bot->id, $e->getMessage()));
        }
    }

    /**
     * Forgets the cached plugin list, and loads the autoloaders again from the folders now on disk.
     */
    private function refresh(): void
    {
        $this->registry->forget();
        $this->registry->registerAutoloaders();
    }

    /**
     * Drops the compiled copy of each plugin file from this process's OPcache. A new version has the same file names, and a
     * server that does not check timestamps would otherwise keep showing the old plugin in the panel (D-007).
     */
    private function forgetCompiled(string $directory): void
    {
        if (! function_exists('opcache_invalidate')) {
            return;
        }

        foreach (File::allFiles($directory) as $file) {
            if ($file->getExtension() === 'php') {
                opcache_invalidate($file->getPathname(), true);
            }
        }
    }

    /**
     * Restarts the workers, so none keeps running a previous version of a plugin (D-007).
     */
    private function restartWorkers(): void
    {
        if (config('plugins.restart_workers') === false) {
            return;
        }

        try {
            Artisan::call('horizon:terminate');
        } catch (Throwable $e) {
            Log::warning('The workers could not be restarted: '.$e->getMessage());
        }
    }

    private function folderOf(string $slug): string
    {
        return config()->string('plugins.path').DIRECTORY_SEPARATOR.$slug;
    }

    private function backupDirectory(): string
    {
        $directory = config()->string('plugins.path').DIRECTORY_SEPARATOR.'.backups';

        File::ensureDirectoryExists($directory);

        return $directory;
    }
}
