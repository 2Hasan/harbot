<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Plugins\PackageException;
use App\Plugins\PluginInstaller;
use Illuminate\Console\Command;

class PluginUninstall extends Command
{
    protected $signature = 'plugin:uninstall {slug : The plugin slug} {--drop-data : Also drop its tables and settings}';

    protected $description = 'Remove a plugin, optionally with its tables and settings';

    public function handle(PluginInstaller $installer): int
    {
        $slug = (string) $this->argument('slug');
        $dropData = (bool) $this->option('drop-data');

        try {
            $installer->uninstall($slug, $dropData);
        } catch (PackageException $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        $this->components->info($dropData
            ? sprintf('Removed %s, with its data and tables.', $slug)
            : sprintf('Removed %s. Its data and tables are kept for a later reinstall.', $slug));

        return self::SUCCESS;
    }
}
