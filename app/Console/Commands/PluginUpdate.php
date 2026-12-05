<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Plugins\PackageException;
use App\Plugins\PluginInstaller;
use Illuminate\Console\Command;

class PluginUpdate extends Command
{
    protected $signature = 'plugin:update {zip : Path to the plugin ZIP package with a higher version}';

    protected $description = 'Update an installed plugin to a higher version from a ZIP package';

    public function handle(PluginInstaller $installer): int
    {
        try {
            $plugin = $installer->update((string) $this->argument('zip'));
        } catch (PackageException $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        $this->components->info(sprintf('Updated %s to version %s.', $plugin->slug, $plugin->version));

        return self::SUCCESS;
    }
}
