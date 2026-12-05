<?php

namespace App\Plugins\Contracts;

/**
 * Recurring tasks (§4). The scheduler arrives in phase 10.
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
