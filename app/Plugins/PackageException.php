<?php

declare(strict_types=1);

namespace App\Plugins;

use RuntimeException;

/**
 * A plugin package or install step was refused. The message is Arabic, because the panel shows it to the owner.
 */
class PackageException extends RuntimeException
{
    public function __construct(
        public readonly string $key,
        string $message,
    ) {
        parent::__construct($message);
    }

    /**
     * @param  array<string, string>  $replace
     */
    public static function because(string $key, array $replace = []): self
    {
        $line = __('plugins.errors.'.$key, $replace);

        return new self($key, is_string($line) ? $line : $key);
    }
}
