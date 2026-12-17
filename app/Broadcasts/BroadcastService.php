<?php

declare(strict_types=1);

namespace App\Broadcasts;

use App\Audit\AuditLogger;
use App\Enums\AlertType;
use App\Enums\BroadcastStatus;
use App\Enums\RecipientStatus;
use App\Filament\Resources\Broadcasts\BroadcastResource;
use App\Jobs\PrepareBroadcast;
use App\Jobs\SendBroadcastMessage;
use App\Models\Bot;
use App\Models\Broadcast;
use App\Models\BroadcastRecipient;
use App\Operations\Alerts;
use App\Operations\OperatorSettings;
use App\Telegram\Redact;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use SergiX44\Nutgram\Telegram\Exceptions\TelegramException;

/**
 * The broadcast lifecycle (§7): create, schedule, start, pause, resume, cancel, and finish. Every change is one guarded
 * update, so two operators, or a scheduler and a click, can never start or finish the same broadcast twice.
 */
final class BroadcastService
{
    public function __construct(
        private readonly BroadcastDelivery $delivery,
        private readonly AuditLogger $audit,
        private readonly Alerts $alerts,
        private readonly OperatorSettings $operator,
    ) {}

    /**
     * Stores a draft. The content and the audience are checked first.
     */
    public function create(Bot $bot, BroadcastContent $content, AudienceFilters $filters): Broadcast
    {
        $problem = $content->problem() ?? $filters->problem();

        if ($problem !== null) {
            throw new BroadcastException($problem);
        }

        $broadcast = Broadcast::query()->create([
            'bot_id' => $bot->id,
            'content' => $content->toArray(),
            'filters' => $filters->toArray(),
            'status' => BroadcastStatus::Draft,
        ]);

        $this->audit->record('broadcast.created', $broadcast, ['after' => ['status' => BroadcastStatus::Draft->value]]);

        return $broadcast;
    }

    /**
     * Sets a time for a draft. The time is given in UTC; the panel converts it from the bot's time zone.
     */
    public function schedule(Broadcast $broadcast, CarbonImmutable $at): void
    {
        if ($at->lessThanOrEqualTo(now()->addMinute())) {
            throw new BroadcastException(__('broadcasts.errors.time_in_past'));
        }

        $updated = Broadcast::query()
            ->whereKey($broadcast->id)
            ->where('status', BroadcastStatus::Draft->value)
            ->update([
                'status' => BroadcastStatus::Scheduled->value,
                'scheduled_at' => $at->utc()->format('Y-m-d H:i:s'),
            ]);

        if ($updated !== 1) {
            throw new BroadcastException(__('broadcasts.errors.not_schedulable'));
        }

        $this->audit->record('broadcast.scheduled', $broadcast, ['after' => ['scheduled_at' => $at->utc()->toIso8601String()]]);
    }

    /**
     * Starts a draft or a scheduled broadcast. The recipients are copied in a queued job, so a large audience never slows the panel.
     *
     * @throws BroadcastException when the bot cannot send now, or the broadcast is not waiting to start
     */
    public function start(Broadcast $broadcast): void
    {
        $bot = $broadcast->sendingBot();

        if ($bot->trashed() || ! $bot->isActive() || $bot->in_maintenance) {
            throw new BroadcastException(__('broadcasts.errors.bot_not_ready'));
        }

        $updated = Broadcast::query()
            ->whereKey($broadcast->id)
            ->whereIn('status', [BroadcastStatus::Draft->value, BroadcastStatus::Scheduled->value])
            ->update([
                'status' => BroadcastStatus::Sending->value,
                'started_at' => now()->format('Y-m-d H:i:s'),
            ]);

        if ($updated !== 1) {
            throw new BroadcastException(__('broadcasts.errors.not_startable'));
        }

        $this->audit->record('broadcast.sent', $broadcast, ['after' => ['status' => BroadcastStatus::Sending->value]]);

        // After the commit, so the job never runs before the broadcast it reads exists in the database.
        PrepareBroadcast::dispatch($broadcast->id)->afterCommit();
    }

    /**
     * Starts every scheduled broadcast that is due. A broadcast whose bot is paused or in maintenance waits for the next run.
     *
     * @return int The number started.
     */
    public function dispatchDue(): int
    {
        $started = 0;

        $due = Broadcast::query()
            ->where('status', BroadcastStatus::Scheduled->value)
            ->where('scheduled_at', '<=', now())
            ->orderBy('scheduled_at')
            ->get();

        foreach ($due as $broadcast) {
            try {
                $this->start($broadcast);
                $started++;
            } catch (BroadcastException) {
                // The bot is not ready yet. The broadcast stays scheduled and is tried again on the next run.
            }
        }

        return $started;
    }

    public function pause(Broadcast $broadcast): void
    {
        $updated = Broadcast::query()
            ->whereKey($broadcast->id)
            ->where('status', BroadcastStatus::Sending->value)
            ->update(['status' => BroadcastStatus::Paused->value]);

        if ($updated !== 1) {
            throw new BroadcastException(__('broadcasts.errors.not_pausable'));
        }

        $this->audit->record('broadcast.paused', $broadcast, ['after' => ['status' => BroadcastStatus::Paused->value]]);
    }

    /**
     * Continues a paused broadcast. Its pending recipients are queued again. A job that was already queued finds the
     * broadcast sending and sends once; the claim on each recipient stops a second send.
     */
    public function resume(Broadcast $broadcast): void
    {
        $updated = Broadcast::query()
            ->whereKey($broadcast->id)
            ->where('status', BroadcastStatus::Paused->value)
            ->update(['status' => BroadcastStatus::Sending->value]);

        if ($updated !== 1) {
            throw new BroadcastException(__('broadcasts.errors.not_resumable'));
        }

        $this->audit->record('broadcast.resumed', $broadcast, ['after' => ['status' => BroadcastStatus::Sending->value]]);

        // The pause may have come before the recipients were copied. The job copies them once, then queues the pending ones.
        PrepareBroadcast::dispatch($broadcast->id)->afterCommit();
    }

    /**
     * Stops a broadcast for good. Recipients not yet sent to are cancelled; a message already on its way is still delivered.
     */
    public function cancel(Broadcast $broadcast): void
    {
        $updated = Broadcast::query()
            ->whereKey($broadcast->id)
            ->whereIn('status', [
                BroadcastStatus::Draft->value,
                BroadcastStatus::Scheduled->value,
                BroadcastStatus::Sending->value,
                BroadcastStatus::Paused->value,
            ])
            ->update(['status' => BroadcastStatus::Cancelled->value]);

        if ($updated !== 1) {
            throw new BroadcastException(__('broadcasts.errors.not_cancellable'));
        }

        BroadcastRecipient::query()
            ->where('broadcast_id', $broadcast->id)
            ->where('status', RecipientStatus::Pending->value)
            ->update(['status' => RecipientStatus::Cancelled->value]);

        $this->audit->record('broadcast.cancelled', $broadcast, ['after' => ['status' => BroadcastStatus::Cancelled->value]]);

        $this->settle($broadcast->id);
    }

    /**
     * Queues one job for each recipient still pending. Each job checks the broadcast and the bot when it runs.
     */
    public function dispatchPending(Broadcast $broadcast): void
    {
        BroadcastRecipient::query()
            ->where('broadcast_id', $broadcast->id)
            ->where('status', RecipientStatus::Pending->value)
            ->orderBy('id')
            ->chunkById(500, function ($recipients): void {
                foreach ($recipients as $recipient) {
                    SendBroadcastMessage::dispatch($recipient->id);
                }
            });
    }

    /**
     * Sends the content to the operator's own chat, so it can be checked before anyone else gets it.
     *
     * @throws BroadcastException when no owner is set, or Telegram refuses the test
     */
    public function sendTest(Bot $bot, BroadcastContent $content): void
    {
        $problem = $content->problem();

        if ($problem !== null) {
            throw new BroadcastException($problem);
        }

        $owner = $this->operator->ownerTelegramId();

        if ($owner === null) {
            throw new BroadcastException(__('broadcasts.errors.test_no_owner'));
        }

        try {
            $this->delivery->test($bot, $content, $owner);
        } catch (TelegramException $e) {
            throw new BroadcastException(__('broadcasts.errors.test_failed', [
                'reason' => Redact::token($e->getMessage(), $bot->token),
            ]));
        }
    }

    /**
     * Closes a broadcast once no recipient is pending or sending. A running broadcast completes; a cancelled one stays cancelled.
     * The owner is told the final counts, once.
     */
    public function settle(int $broadcastId): void
    {
        $open = BroadcastRecipient::query()
            ->where('broadcast_id', $broadcastId)
            ->whereIn('status', [RecipientStatus::Pending->value, RecipientStatus::Sending->value])
            ->exists();

        if ($open) {
            return;
        }

        $closed = Broadcast::query()
            ->whereKey($broadcastId)
            ->whereNotNull('started_at')
            ->whereNull('finished_at')
            ->whereIn('status', [BroadcastStatus::Sending->value, BroadcastStatus::Cancelled->value])
            ->update([
                'status' => DB::raw("CASE WHEN status = 'sending' THEN 'completed' ELSE status END"),
                'finished_at' => now()->format('Y-m-d H:i:s'),
            ]);

        if ($closed !== 1) {
            return;
        }

        $broadcast = Broadcast::query()->findOrFail($broadcastId);
        $completed = $broadcast->status === BroadcastStatus::Completed;

        // A cancellation was audited when it happened. Only the completion is new.
        if ($completed) {
            $this->audit->record('broadcast.completed', $broadcast, [
                'after' => ['status' => $broadcast->status->value, 'sent' => $broadcast->sent, 'failed' => $broadcast->failed, 'blocked' => $broadcast->blocked],
            ]);
        }

        $this->alerts->send(AlertType::Broadcast, $this->summary($broadcast, $completed));
    }

    /**
     * Closes the recipients whose worker stopped mid-send. They are counted as failed: Telegram may have delivered the message,
     * so sending it again would risk a duplicate. Runs from the scheduler.
     *
     * @return int The number of recipients closed.
     */
    public function recoverStuck(): int
    {
        $cutoff = now()->subMinutes(config()->integer('platform.broadcasts.stuck_after_minutes', 15))->format('Y-m-d H:i:s');

        $stuck = BroadcastRecipient::query()
            ->where('status', RecipientStatus::Sending->value)
            ->where('updated_at', '<', $cutoff)
            ->get(['id', 'broadcast_id']);

        $closed = 0;

        foreach ($stuck->groupBy('broadcast_id') as $broadcastId => $recipients) {
            $affected = BroadcastRecipient::query()
                ->whereIn('id', $recipients->pluck('id')->all())
                ->where('status', RecipientStatus::Sending->value)
                ->update([
                    'status' => RecipientStatus::Failed->value,
                    'error' => 'The worker stopped before Telegram answered. The outcome is unknown.',
                ]);

            if ($affected > 0) {
                Broadcast::query()->whereKey((int) $broadcastId)->increment('failed', $affected);
                $closed += $affected;
            }

            $this->settle((int) $broadcastId);
        }

        return $closed;
    }

    private function summary(Broadcast $broadcast, bool $completed): string
    {
        $key = $completed ? 'finished' : 'cancelled';

        return __('broadcasts.alerts.'.$key, [
            'id' => $broadcast->id,
            'bot' => $broadcast->sendingBot()->name,
            'sent' => $broadcast->sent,
            'failed' => $broadcast->failed,
            'blocked' => $broadcast->blocked,
            'total' => $broadcast->total,
        ]).$this->alerts->link(BroadcastResource::getUrl('view', ['record' => $broadcast]));
    }
}
