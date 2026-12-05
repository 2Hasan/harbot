<?php

declare(strict_types=1);

namespace App\Plugins\Contracts;

use App\Plugins\PluginContext;

/**
 * Lifecycle hooks (§4). Installation and removal call them in phase 4; enabling and disabling per bot in phase 5.
 */
interface HasLifecycle
{
    /** Once, after installation. */
    public function installed(): void;

    /** Once, after an update to a higher version. */
    public function updated(string $fromVersion): void;

    /** Once, before removal. */
    public function uninstalling(): void;

    /** When the plugin is enabled for a bot. */
    public function enabledFor(PluginContext $context): void;

    /** When the plugin is disabled for a bot. */
    public function disabledFor(PluginContext $context): void;
}
