<?php

declare(strict_types=1);

namespace App\Plugins;

use App\Models\Plugin;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Runs a plugin's own migrations, and undoes them (§4, migrations).
 *
 * Each plugin's migrations are tracked in plugin_migrations, apart from the system's migrations. The
 * whole run is one transaction, which PostgreSQL allows for DDL (D-004). A table outside the plugin's
 * prefix rolls the run back and is reported (D-011).
 */
final class PluginMigrator
{
    /**
     * Runs the plugin's migrations that have not run yet, in file-name order.
     *
     * @return int How many migrations ran.
     *
     * @throws PackageException when a table lacks the plugin's prefix, or a migration fails
     */
    public function up(Plugin $plugin, string $directory): int
    {
        $pending = [];

        foreach ($this->files($directory) as $file) {
            if (! $this->hasRun($plugin, basename($file))) {
                $pending[] = $file;
            }
        }

        if ($pending === []) {
            return 0;
        }

        $before = $this->tables();

        try {
            DB::transaction(function () use ($plugin, $pending, $before): void {
                foreach ($pending as $file) {
                    $this->invoke($this->migration($file), 'up');

                    DB::table('plugin_migrations')->insert([
                        'plugin_id' => $plugin->id,
                        'migration' => basename($file),
                        'created_at' => now(),
                    ]);
                }

                // Checked inside the transaction, so a bad table is rolled back with the rest.
                $strays = array_values(array_filter(
                    array_diff($this->tables(), $before),
                    fn (string $table): bool => ! str_starts_with($table, PluginTable::prefix($plugin->slug)),
                ));

                if ($strays !== []) {
                    throw PackageException::because('unprefixed_table', [
                        'slug' => $plugin->slug,
                        'table' => implode(', ', $strays),
                    ]);
                }
            });
        } catch (PackageException $e) {
            throw $e;
        } catch (Throwable $e) {
            throw PackageException::because('migration_failed', ['reason' => $e->getMessage()]);
        }

        return count($pending);
    }

    /**
     * Undoes every migration this plugin ran, newest first. Used by uninstall with the data option.
     *
     * @throws PackageException when a migration file is missing, so nothing is left half undone
     */
    public function down(Plugin $plugin, string $directory): void
    {
        $ran = DB::table('plugin_migrations')
            ->where('plugin_id', $plugin->id)
            ->orderByDesc('id')
            ->pluck('migration')
            ->map(fn (mixed $name): string => is_scalar($name) ? (string) $name : '')
            ->all();

        DB::transaction(function () use ($plugin, $ran, $directory): void {
            foreach ($ran as $name) {
                $file = $directory.DIRECTORY_SEPARATOR.'src'.DIRECTORY_SEPARATOR.'migrations'.DIRECTORY_SEPARATOR.$name;

                if (! is_file($file)) {
                    throw PackageException::because('rollback_failed', ['name' => (string) $name]);
                }

                $this->invoke($this->migration($file), 'down');

                DB::table('plugin_migrations')
                    ->where('plugin_id', $plugin->id)
                    ->where('migration', $name)
                    ->delete();
            }
        });
    }

    /**
     * The plugin's migration files, sorted by name.
     *
     * @return list<string>
     */
    public function files(string $directory): array
    {
        $files = glob($directory.DIRECTORY_SEPARATOR.'src'.DIRECTORY_SEPARATOR.'migrations'.DIRECTORY_SEPARATOR.'*.php') ?: [];

        sort($files);

        return $files;
    }

    private function hasRun(Plugin $plugin, string $name): bool
    {
        return DB::table('plugin_migrations')
            ->where('plugin_id', $plugin->id)
            ->where('migration', $name)
            ->exists();
    }

    /**
     * Calls up() or down() on a migration. Laravel's base class does not declare them, so the method is checked first.
     */
    private function invoke(object $migration, string $method): void
    {
        if (! method_exists($migration, $method)) {
            throw PackageException::because('migration_failed', ['reason' => 'the migration has no '.$method.'() method']);
        }

        $migration->{$method}();
    }

    /**
     * Each migration file returns one migration object.
     */
    private function migration(string $file): Migration
    {
        $migration = require $file;

        if (! $migration instanceof Migration) {
            throw PackageException::because('migration_failed', ['reason' => basename($file).' does not return a migration']);
        }

        return $migration;
    }

    /**
     * @return list<string>
     */
    private function tables(): array
    {
        // Unqualified names: getTableListing() otherwise returns "public.name" on PostgreSQL, which breaks the prefix check.
        return Schema::getTableListing(null, false);
    }
}
