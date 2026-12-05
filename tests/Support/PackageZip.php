<?php

namespace Tests\Support;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ZipArchive;

/**
 * Builds plugin ZIP packages for the tests, from plain files or from a plugin folder (§4).
 */
final class PackageZip
{
    /**
     * @param  array<string, string>  $files  Entry name => contents.
     * @param  list<string>  $symlinks  Entry names stored as Unix symbolic links.
     */
    public static function make(array $files, array $symlinks = []): string
    {
        $directory = storage_path('framework/testing/packages');

        if (! is_dir($directory)) {
            mkdir($directory, 0777, true);
        }

        $path = $directory.DIRECTORY_SEPARATOR.uniqid('package', true).'.zip';
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);

        foreach ($files as $name => $contents) {
            $zip->addFromString($name, $contents);
        }

        foreach ($symlinks as $name) {
            $zip->addFromString($name, 'target.php');
            $zip->setExternalAttributesName($name, ZipArchive::OPSYS_UNIX, 0120777 << 16);
        }

        $zip->close();

        return $path;
    }

    /**
     * A package made from a plugin folder. The manifest changes are merged into plugin.json, the extra files are
     * added, and the prefix puts every entry inside one top-level folder.
     *
     * @param  array<string, mixed>  $manifestChanges
     * @param  array<string, string>  $extraFiles
     */
    public static function fromFolder(string $folder, string $prefix = '', array $manifestChanges = [], array $extraFiles = []): string
    {
        $files = [];

        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($folder, FilesystemIterator::SKIP_DOTS));

        foreach ($iterator as $file) {
            if (! $file instanceof \SplFileInfo || ! $file->isFile()) {
                continue;
            }

            $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($folder) + 1));
            $contents = (string) file_get_contents($file->getPathname());

            if ($relative === 'plugin.json' && $manifestChanges !== []) {
                $json = json_decode($contents, true);
                $contents = json_encode(
                    array_merge(is_array($json) ? $json : [], $manifestChanges),
                    JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR,
                );
            }

            $files[$prefix.$relative] = $contents;
        }

        foreach ($extraFiles as $name => $contents) {
            $files[$prefix.$name] = $contents;
        }

        return self::make($files);
    }
}
