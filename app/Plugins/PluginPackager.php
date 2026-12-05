<?php

declare(strict_types=1);

namespace App\Plugins;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Throwable;
use ZipArchive;

/**
 * Checks an uploaded plugin package before anything is installed (§4, upload validation).
 *
 * The archive checks run before any file is extracted. The manifest and duplicate checks run on the
 * extracted copy, which sits in a staging folder inside the plugins folder until it is installed.
 */
final class PluginPackager
{
    /** Operating-system clutter: skipped, and never extracted (§4, step 5). */
    private const CLUTTER = ['__MACOSX', '.DS_Store', 'Thumbs.db'];

    /** The only file extensions a package may contain (§4, step 6). */
    private const EXTENSIONS = ['php', 'json', 'md'];

    private const SYMLINK_MODE = 0xA000;

    public function __construct(private readonly PluginRegistry $registry) {}

    /**
     * Checks the package, extracts it to a staging folder, and returns the manifest of the staged plugin.
     * The staging folder is removed again when any check fails.
     *
     * @param  bool  $update  true when the package replaces an installed plugin with a higher version
     *
     * @throws PackageException
     */
    public function prepare(string $zipPath, bool $update): PluginManifest
    {
        $this->checkMime($zipPath);

        $zip = new ZipArchive;

        if ($zip->open($zipPath) !== true) {
            throw PackageException::because('not_zip');
        }

        $staging = $this->stagingDirectory();

        try {
            $entries = $this->inspect($zip);
            $prefix = $this->rootPrefix($entries);
            $this->extract($zip, $entries, $prefix, $staging);

            $manifest = $this->manifestOf($staging);
            $this->checkDuplicates($manifest, $update);

            return $manifest;
        } catch (Throwable $e) {
            File::deleteDirectory($staging);

            throw $e;
        } finally {
            $zip->close();
        }
    }

    /**
     * The package must be a real ZIP, by its content and not only by its name (§4, step 1).
     */
    private function checkMime(string $path): void
    {
        $info = finfo_open(FILEINFO_MIME_TYPE);
        $type = $info === false ? false : finfo_file($info, $path);

        if (! in_array($type, ['application/zip', 'application/x-zip-compressed'], true)) {
            throw PackageException::because('not_zip');
        }
    }

    /**
     * Checks every entry of the archive without extracting anything (§4, steps 2 to 6).
     *
     * @return list<array{index: int, name: string}> The files to extract, clutter excluded.
     */
    private function inspect(ZipArchive $zip): array
    {
        $count = $zip->numFiles;
        $maxEntries = config()->integer('plugins.max_entries', 200);

        if ($count > $maxEntries) {
            throw PackageException::because('too_many_entries', ['max' => (string) $maxEntries]);
        }

        $maxBytes = config()->integer('plugins.max_uncompressed_bytes', 20 * 1024 * 1024);
        $maxRatio = config()->integer('plugins.max_compression_ratio', 100);
        $total = 0;
        $entries = [];

        for ($index = 0; $index < $count; $index++) {
            $stat = $zip->statIndex($index);

            if ($stat === false) {
                throw PackageException::because('not_zip');
            }

            $name = (string) $stat['name'];
            $size = (int) $stat['size'];
            $compressed = (int) $stat['comp_size'];

            $total += $size;

            if ($total > $maxBytes) {
                throw PackageException::because('too_large', ['max' => (string) intdiv($maxBytes, 1024 * 1024)]);
            }

            if ($size > 0 && ($compressed === 0 || $size / $compressed > $maxRatio)) {
                throw PackageException::because('compression_ratio');
            }

            $this->checkPath($name);
            $this->checkNotSymlink($zip, $index, $name);

            if ($this->isClutter($name) || str_ends_with($name, '/')) {
                continue;
            }

            $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));

            if (! in_array($extension, self::EXTENSIONS, true)) {
                throw PackageException::because('forbidden_extension', ['name' => $name]);
            }

            $entries[] = ['index' => $index, 'name' => $name];
        }

        return $entries;
    }

    /**
     * Rejects names that could leave the folder: "..", absolute paths, backslashes, null bytes, drive prefixes (§4, step 3).
     */
    private function checkPath(string $name): void
    {
        $unsafe = str_contains($name, '..')
            || str_starts_with($name, '/')
            || str_contains($name, '\\')
            || str_contains($name, "\0")
            || preg_match('/^[A-Za-z]:/', $name) === 1;

        if ($unsafe) {
            throw PackageException::because('unsafe_path', ['name' => $name]);
        }
    }

    /**
     * A symbolic link in the archive is refused (§4, step 4).
     */
    private function checkNotSymlink(ZipArchive $zip, int $index, string $name): void
    {
        $opsys = 0;
        $attributes = 0;

        if ($zip->getExternalAttributesIndex($index, $opsys, $attributes) && $opsys === ZipArchive::OPSYS_UNIX) {
            $mode = ($attributes >> 16) & 0xF000;

            if ($mode === self::SYMLINK_MODE) {
                throw PackageException::because('symlink', ['name' => $name]);
            }
        }
    }

    private function isClutter(string $name): bool
    {
        $first = explode('/', $name)[0];

        return in_array($first, self::CLUTTER, true) || in_array(basename($name), self::CLUTTER, true);
    }

    /**
     * The folder inside the archive that holds plugin.json, or '' when the files sit at the root (§4, package format).
     *
     * @param  list<array{index: int, name: string}>  $entries
     */
    private function rootPrefix(array $entries): string
    {
        $names = array_column($entries, 'name');
        $first = null;
        $single = $names !== [];

        foreach ($names as $name) {
            $segments = explode('/', $name);

            if (count($segments) < 2 || ($first !== null && $first !== $segments[0])) {
                $single = false;
                break;
            }

            $first ??= $segments[0];
        }

        $prefix = $single && $first !== null ? $first.'/' : '';

        if (! in_array($prefix.'plugin.json', $names, true)) {
            throw PackageException::because('no_manifest');
        }

        return $prefix;
    }

    /**
     * @param  list<array{index: int, name: string}>  $entries
     */
    private function extract(ZipArchive $zip, array $entries, string $prefix, string $staging): void
    {
        File::ensureDirectoryExists($staging);

        foreach ($entries as $entry) {
            $relative = substr($entry['name'], strlen($prefix));

            if ($relative === '') {
                continue;
            }

            $target = $staging.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $relative);
            $contents = $zip->getFromIndex($entry['index']);

            if ($contents === false) {
                throw PackageException::because('not_zip');
            }

            File::ensureDirectoryExists(dirname($target));
            File::put($target, $contents);
        }
    }

    /**
     * The staged plugin's manifest. Its path is the staging folder.
     */
    private function manifestOf(string $staging): PluginManifest
    {
        try {
            return PluginManifest::load($staging);
        } catch (PluginException $e) {
            $reason = str_replace($staging, '', $e->getMessage());

            throw PackageException::because('manifest_invalid', ['reason' => trim($reason)]);
        }
    }

    /**
     * Slug and version rules (§4, step 8): an install needs a new slug, an update needs a higher version,
     * and no command may already belong to another plugin.
     */
    private function checkDuplicates(PluginManifest $manifest, bool $update): void
    {
        $existing = $this->registry->manifest($manifest->slug);

        if ($update) {
            if ($existing === null) {
                throw PackageException::because('not_installed');
            }

            if (version_compare($manifest->version, $existing->version, '<=')) {
                throw PackageException::because('not_newer', ['new' => $manifest->version, 'old' => $existing->version]);
            }
        } elseif ($existing !== null) {
            throw PackageException::because('already_installed', ['version' => $existing->version]);
        }

        foreach ($this->registry->manifests() as $slug => $other) {
            if ($slug === $manifest->slug) {
                continue;
            }

            foreach ($manifest->commandNames() as $command) {
                if (in_array($command, $other->commandNames(), true)) {
                    throw PackageException::because('command_taken', ['command' => $command]);
                }
            }
        }
    }

    private function stagingDirectory(): string
    {
        return config()->string('plugins.path').DIRECTORY_SEPARATOR.'.staging'.DIRECTORY_SEPARATOR.Str::uuid();
    }
}
