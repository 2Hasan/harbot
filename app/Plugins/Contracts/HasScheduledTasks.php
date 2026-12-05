<?php

declare(strict_types=1);

namespace App\Plugins\Contracts;

/**
 * Recurring tasks (§4, §9). Runs where the plugin is enabled, the bot is active, and it is not in maintenance.
 */
interface HasScheduledTasks
{
    /**
     * Each task: a unique name, a cron expression, and a handler: fn (PluginContext $context): void.
     *
     * @return array<string, array{cron: string, handler: callable}>
     */
    public function tasks(): array;
}
