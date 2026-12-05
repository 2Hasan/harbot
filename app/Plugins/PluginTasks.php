<?php

declare(strict_types=1);

namespace App\Plugins;

use App\Enums\BotStatus;
use App\Jobs\RunPluginTask;
use App\Models\Bot;
use App\Models\PluginAssignment;
use App\Plugins\Contracts\HasScheduledTasks;
use Carbon\CarbonImmutable;
use Cron\CronExpression;
use Illuminate\Support\Collection;
use Throwable;

/**
 * Scheduled plugin tasks (§9): which tasks a plugin declares, which are due for a bot now, and when they run next.
 *
 * A task runs only where its plugin is enabled, the bot is active, and the bot is not in maintenance. Cron expressions are read
 * in the bot's own time zone.
 */
final class PluginTasks
{
    public function __construct(
        private readonly PluginRegistry $registry,
        private readonly PluginRuntime $runtime,
    ) {}

    /**
     * The tasks a plugin declares, by name. A plugin that does not declare tasks, or cannot be loaded, has none.
     *
     * @return array<string, array{cron: string, handler: callable}>
     */
    public function definitions(string $slug): array
    {
        $manifest = $this->registry->manifest($slug);

        if ($manifest === null) {
            return [];
        }

        try {
            $plugin = $this->registry->instantiate($manifest);
        } catch (Throwable) {
            return [];
        }

        return $plugin instanceof HasScheduledTasks ? $plugin->tasks() : [];
    }

    /**
     * Each task that is due for the bot at this moment, as plugin slug and task name.
     *
     * @return list<array{slug: string, task: string}>
     */
    public function due(Bot $bot, CarbonImmutable $now): array
    {
        if (! $this->canRun($bot)) {
            return [];
        }

        $due = [];

        foreach ($this->runtime->enabledFor($bot) as $manifest) {
            foreach ($this->definitions($manifest->slug) as $task => $definition) {
                if (CronExpression::factory($definition['cron'])->isDue($now->setTimezone($bot->time_zone))) {
                    $due[] = ['slug' => $manifest->slug, 'task' => $task];
                }
            }
        }

        return $due;
    }

    /**
     * The next time a cron expression fires, in the bot's time zone. Null when the expression is not valid.
     */
    public function nextRun(string $cron, string $timeZone): ?CarbonImmutable
    {
        try {
            return CarbonImmutable::instance(CronExpression::factory($cron)->getNextRunDate('now', 0, false, $timeZone));
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Queues a task for every bot the plugin is enabled on, now. A bot that cannot run tasks right now is left out.
     *
     * @return int The number of runs queued.
     */
    public function runNow(string $slug, string $task): int
    {
        $queued = 0;

        foreach ($this->enabledBots($slug) as $bot) {
            if ($this->canRun($bot)) {
                RunPluginTask::dispatch($bot->id, $slug, $task);
                $queued++;
            }
        }

        return $queued;
    }

    /**
     * The active bots the plugin is enabled on.
     *
     * @return Collection<int, Bot>
     */
    public function enabledBots(string $slug): Collection
    {
        $botIds = PluginAssignment::query()
            ->where('enabled', true)
            ->whereHas('plugin', fn ($query) => $query->where('slug', $slug))
            ->pluck('bot_id');

        return Bot::query()
            ->whereIn('id', $botIds)
            ->where('status', BotStatus::Active)
            ->orderBy('name')
            ->get()
            ->values();
    }

    /**
     * A bot whose tasks may run: active, not deleted, and not in maintenance.
     */
    public function canRun(Bot $bot): bool
    {
        return $bot->isActive() && ! $bot->in_maintenance;
    }
}
