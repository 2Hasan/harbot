<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\BotStatus;
use App\Jobs\RunPluginTask;
use App\Models\Bot;
use App\Plugins\PluginTasks;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

/**
 * Queues the scheduled plugin tasks that are due now, for every active bot (§9). The scheduler runs it every minute.
 */
class RunPluginTasks extends Command
{
    protected $signature = 'plugins:run-tasks';

    protected $description = 'Queue the scheduled plugin tasks that are due now.';

    public function handle(PluginTasks $tasks): int
    {
        $now = CarbonImmutable::now();
        $queued = 0;

        foreach (Bot::query()->where('status', BotStatus::Active)->get() as $bot) {
            foreach ($tasks->due($bot, $now) as $due) {
                RunPluginTask::dispatch($bot->id, $due['slug'], $due['task']);
                $queued++;
            }
        }

        $this->info("Queued {$queued} plugin task run(s).");

        return self::SUCCESS;
    }
}
