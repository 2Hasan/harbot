<?php

declare(strict_types=1);

namespace App\Plugins;

use Illuminate\Support\Facades\Process;

use function Illuminate\Support\php_binary;

/**
 * Loads a candidate plugin in a separate PHP process (§4, installation). A syntax error or a class that
 * clashes with an already loaded one then cannot crash the panel request.
 */
final class PluginVerifier
{
    /**
     * @throws PackageException when the plugin does not load or does not match its manifest
     */
    public function verify(string $directory): void
    {
        // Not PHP_BINARY: behind PHP-FPM that is the FPM server, which cannot run artisan, so every upload would fail.
        $result = Process::timeout(60)->run([php_binary(), base_path('artisan'), 'plugin:verify', $directory]);

        if ($result->failed()) {
            $reason = trim($result->errorOutput()) !== '' ? trim($result->errorOutput()) : trim($result->output());

            throw PackageException::because('verification_failed', ['reason' => $reason]);
        }
    }
}
