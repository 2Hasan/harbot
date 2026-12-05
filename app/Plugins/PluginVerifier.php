<?php

declare(strict_types=1);

namespace App\Plugins;

use Illuminate\Support\Facades\Process;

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
        $result = Process::timeout(60)->run([PHP_BINARY, base_path('artisan'), 'plugin:verify', $directory]);

        if ($result->failed()) {
            $reason = trim($result->errorOutput()) !== '' ? trim($result->errorOutput()) : trim($result->output());

            throw PackageException::because('verification_failed', ['reason' => $reason]);
        }
    }
}
