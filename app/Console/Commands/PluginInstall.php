<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Plugins\PackageException;
use App\Plugins\PluginInstaller;
use Illuminate\Console\Command;

class PluginInstall extends Command
{
    protected $signature = 'plugin:install {zip : Path to the plugin ZIP package}';

    protected $description = 'Install a plugin from a ZIP package';

    public function handle(PluginInstaller $installer): int
    {
        try {
            $plugin = $installer->install((string) $this->argument('zip'));
        } catch (PackageException $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        $this->components->info(sprintf('Installed %s version %s.', $plugin->slug, $plugin->version));

        return self::SUCCESS;
    }
}
