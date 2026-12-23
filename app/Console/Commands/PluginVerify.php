<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Plugins\Contracts\HasSettings;
use App\Plugins\PluginManifest;
use App\Plugins\PluginRegistry;
use App\Plugins\SettingField;
use Illuminate\Console\Command;
use RuntimeException;
use Throwable;

/**
 * Checks one plugin folder in a fresh process: the main class loads, implements BotPlugin, and its
 * commands() match plugin.json. The installer runs it through PluginVerifier (§4).
 */
class PluginVerify extends Command
{
    protected $signature = 'plugin:verify {path : The plugin folder to check}';

    protected $description = 'Load a plugin in a fresh process and check it against its plugin.json';

    public function handle(PluginRegistry $registry): int
    {
        $directory = (string) $this->argument('path');

        try {
            $manifest = PluginManifest::load($directory);
            $registry->autoload($manifest);

            $plugin = $registry->instantiate($manifest);

            $declared = $plugin->commands();
            $expected = $manifest->commands;

            ksort($declared);
            ksort($expected);

            if ($declared !== $expected) {
                throw new RuntimeException('commands() does not match the commands in plugin.json.');
            }

            // A bad settings field would break the form on every bot page, so the install is refused with the reason.
            if ($plugin instanceof HasSettings) {
                SettingField::listFrom($plugin->settings(), strict: true);
            }
        } catch (Throwable $e) {
            fwrite(STDERR, $e->getMessage()."\n");

            return self::FAILURE;
        }

        $this->components->info('The plugin loads and matches its manifest.');

        return self::SUCCESS;
    }
}
