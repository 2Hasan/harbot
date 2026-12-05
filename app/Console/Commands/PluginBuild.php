<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Plugins\PluginException;
use App\Plugins\PluginManifest;
use App\Plugins\PluginRegistry;
use FilesystemIterator;
use Illuminate\Console\Command;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ZipArchive;

class PluginBuild extends Command
{
    protected $signature = 'plugin:build {slug : The slug of the plugin folder to package}';

    protected $description = 'Package a plugin folder into a ZIP ready for upload';

    /** Only these files go into a package (§4, upload rules). Operating-system clutter is skipped. */
    private const ALLOWED_EXTENSIONS = ['php', 'json', 'md'];

    private const SKIPPED_NAMES = ['.DS_Store', 'Thumbs.db', '__MACOSX'];

    public function handle(PluginRegistry $registry): int
    {
        $slug = (string) $this->argument('slug');
        $directory = config()->string('plugins.path').DIRECTORY_SEPARATOR.$slug;

        try {
            $manifest = PluginManifest::load($directory);
        } catch (PluginException $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        $output = storage_path('plugins'.DIRECTORY_SEPARATOR.'builds');

        if (! is_dir($output)) {
            mkdir($output, 0777, true);
        }

        $target = $output.DIRECTORY_SEPARATOR.$manifest->slug.'-'.$manifest->version.'.zip';

        $zip = new ZipArchive;

        if ($zip->open($target, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            $this->components->error('The ZIP file could not be created at '.$target);

            return self::FAILURE;
        }

        // Files sit at the root of the archive, as §4 describes, so the folder name is not part of the package.
        $files = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
        );

        foreach ($files as $file) {
            if (! $file instanceof \SplFileInfo) {
                continue;
            }

            $path = $file->getPathname();
            $relative = str_replace('\\', '/', substr($path, strlen($directory) + 1));

            if (array_intersect(explode('/', $relative), self::SKIPPED_NAMES) !== []) {
                continue;
            }

            if (! $file->isFile() || ! in_array(strtolower($file->getExtension()), self::ALLOWED_EXTENSIONS, true)) {
                $this->components->warn('Skipped '.$relative.' (not a plugin file)');

                continue;
            }

            $zip->addFile($path, $relative);
        }

        $zip->close();

        $this->components->info('Built '.$target);

        return self::SUCCESS;
    }
}
