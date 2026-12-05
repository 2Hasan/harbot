<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\Bot;
use App\Telegram\BotRuntime;
use App\Telegram\QueuedUpdate;
use App\Telegram\Redact;
use App\Telegram\Updates\ChatUpdateQueue;
use App\Telegram\Updates\UpdateLogger;
use App\Telegram\Updates\UpdateTrace;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

/**
 * Processes the waiting updates of one chat, in update_id order, on the "updates" queue (§3, D-008).
 *
 * Only one worker runs a chat at a time. A failed update is reported and removed, so one bad update
 * never blocks the rest of the chat. Each job is queued once and not retried, so no update runs twice.
 */
class ProcessChatUpdates implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    // Below Horizon's 60-second worker timeout, so a long batch is never cut off by the worker.
    public int $timeout = 55;

    public function __construct(
        public int $botId,
        public string $chatKey,
    ) {
        $this->onQueue('updates');
    }

    public function handle(ChatUpdateQueue $queue, BotRuntime $runtime): void
    {
        $bot = Bot::withTrashed()->find($this->botId);

        if ($bot === null || ! $bot->isActive()) {
            // A paused or deleted bot receives nothing; anything still waiting is stale.
            $queue->clear($this->botId, $this->chatKey);

            return;
        }

        $lock = $queue->lock($this->botId, $this->chatKey);

        // Another worker is running this chat. It re-checks the queue after releasing its lock.
        if (! $lock->get()) {
            return;
        }

        try {
            $nutgram = $runtime->make($bot);
            $trace = app(UpdateTrace::class);
            $logger = app(UpdateLogger::class);

            while (($payload = $queue->next($this->botId, $this->chatKey)) !== null) {
                $trace->reset();
                $started = hrtime(true);
                $update = null;

                try {
                    /** @var array<string, mixed> $update */
                    $update = json_decode($payload, true, flags: JSON_THROW_ON_ERROR);

                    $nutgram->setRunningMode(new QueuedUpdate($update));
                    $nutgram->run();
                } catch (Throwable $e) {
                    $trace->failedIn(null, $e);
                    Redact::report($e, $bot->token);
                } finally {
                    $queue->remove($this->botId, $this->chatKey, $payload);

                    // Every update that could be read is logged, whatever happened to it (§8).
                    if (is_array($update)) {
                        $logger->record(
                            $bot,
                            $update,
                            $trace,
                            $nutgram->chat()?->id,
                            $nutgram->user()?->id,
                            (int) round((hrtime(true) - $started) / 1_000_000),
                        );
                    }
                }
            }
        } finally {
            $lock->release();
        }

        // Updates that arrived while the lock was held are picked up here, after the release (D-008).
        if ($queue->hasPending($this->botId, $this->chatKey)) {
            self::dispatch($this->botId, $this->chatKey);
        }
    }
}
