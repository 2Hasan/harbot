<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\AlertType;
use App\Enums\MessageSource;
use App\Filament\Resources\Bots\BotResource;
use App\Models\Bot;
use App\Models\PluginTaskRun;
use App\Operations\Alerts;
use App\Plugins\PluginContext;
use App\Plugins\PluginTasks;
use App\Telegram\BotRuntime;
use App\Telegram\Outgoing\OutgoingSource;
use App\Telegram\Redact;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Runs one scheduled task of one plugin for one bot, on the "default" queue (§9).
 *
 * A run that is still going blocks a second run of the same task for the same bot, so tasks never overlap. Each run is recorded with
 * its duration and result. A failure is logged without the token and raises a grouped alert.
 */
class RunPluginTask implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 300;

    public function __construct(
        public int $botId,
        public string $slug,
        public string $task,
    ) {
        $this->onQueue('default');
    }

    public function handle(PluginTasks $tasks, BotRuntime $runtime, Alerts $alerts): void
    {
        $bot = Bot::query()->find($this->botId);

        if ($bot === null || ! $tasks->canRun($bot)) {
            return;
        }

        $definition = $tasks->definitions($this->slug)[$this->task] ?? null;

        if ($definition === null) {
            return;
        }

        $lock = Cache::lock('plugin-task:'.$bot->id.':'.$this->slug.':'.$this->task, 900);

        // A run of this task is already going for this bot. The next minute's run waits for it.
        if (! $lock->get()) {
            return;
        }

        $handler = $definition['handler'];
        $started = hrtime(true);
        $status = 'ok';
        $error = null;

        try {
            $nutgram = $runtime->make($bot);
            $context = new PluginContext($bot, $this->slug, $nutgram);

            OutgoingSource::using(MessageSource::Plugin, fn (): mixed => $handler($context));
        } catch (Throwable $e) {
            $status = 'failed';
            $error = mb_substr(Redact::token($e->getMessage(), $bot->token), 0, 2000);

            Log::error(sprintf('Plugin task %s/%s failed: %s', $this->slug, $this->task, $error), ['bot_id' => $bot->id]);

            $alerts->grouped(AlertType::PluginFailure, $this->slug.'/'.$this->task, fn (int $count): string => __('growth.tasks.failed_alert', [
                'plugin' => $this->slug,
                'task' => $this->task,
                'count' => $count,
            ]).$alerts->link(BotResource::getUrl('view', ['record' => $bot])));
        } finally {
            PluginTaskRun::query()->create([
                'bot_id' => $bot->id,
                'plugin_slug' => $this->slug,
                'task' => $this->task,
                'status' => $status,
                'duration_ms' => (int) round((hrtime(true) - $started) / 1_000_000),
                'error' => $error,
                'ran_at' => now(),
            ]);

            $lock->release();
        }
    }
}
