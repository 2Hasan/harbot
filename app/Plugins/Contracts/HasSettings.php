<?php

declare(strict_types=1);

namespace App\Plugins\Contracts;

/**
 * Settings fields for the plugin's form on the bot page (§4).
 */
interface HasSettings
{
    /**
     * Each field: key, type, Arabic label, required, secret, and default.
     *
     * @return list<array<string, mixed>>
     */
    public function settings(): array;
}
