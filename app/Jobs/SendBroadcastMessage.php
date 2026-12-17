<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Broadcasts\BroadcastDelivery;
use App\Broadcasts\BroadcastService;
use App\Conversations\ConversationLedger;
use App\Enums\BroadcastStatus;
use App\Enums\RecipientStatus;
use App\Models\Broadcast;
use App\Models\BroadcastRecipient;
use App\Telegram\Redact;
use DateTimeInterface;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use SergiX44\Nutgram\Telegram\Exceptions\TelegramException;
use Throwable;

/**
 * Sends one broadcast message to one recipient (§7). Each recipient is sent to at most once: the job claims the recipient
 * before it sends, and no answer from Telegram ever leads to a second send.
 */
class SendBroadcastMessage implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /** Zero means no fixed count. A job waits out a paused bot, so retryUntil bounds it instead. */
    public int $tries = 0;

    public int $timeout = 120;

    /** How long a job waits before it looks again at a bot that is paused or in maintenance. */
    private const WAIT_SECONDS = 120;

    public function __construct(public int $recipientId)
    {
        $this->onQueue('broadcasts');
    }

    public function retryUntil(): DateTimeInterface
    {
        return now()->addDay();
    }

    public function handle(BroadcastDelivery $delivery, BroadcastService $service, ConversationLedger $ledger): void
    {
        $recipient = BroadcastRecipient::query()->with('telegramUser')->find($this->recipientId);

        if ($recipient === null || $recipient->status !== RecipientStatus::Pending) {
            return;
        }

        $broadcast = Broadcast::query()->find($recipient->broadcast_id);

        // Paused, cancelled, or already finished: nothing is sent. Resuming queues the pending recipients again.
        if ($broadcast === null || $broadcast->status !== BroadcastStatus::Sending) {
            return;
        }

        $bot = $broadcast->sendingBot();

        if ($bot->trashed()) {
            $service->cancel($broadcast);

            return;
        }

        if (! $bot->isActive() || $bot->in_maintenance) {
            $this->release(self::WAIT_SECONDS);

            return;
        }

        // The claim comes before the send, so a job that runs twice can never send to the same user twice.
        // It sets updated_at as well: the stuck-recipient sweep measures from it.
        $claimed = BroadcastRecipient::query()
            ->whereKey($recipient->id)
            ->where('status', RecipientStatus::Pending->value)
            ->update(['status' => RecipientStatus::Sending->value, 'updated_at' => now()]);

        if ($claimed !== 1) {
            return;
        }

        $telegramId = $recipient->telegramUser?->telegram_id;

        if (! is_int($telegramId)) {
            $this->close($recipient, $broadcast, RecipientStatus::Failed, 'The user no longer exists.');
            $service->settle($broadcast->id);

            return;
        }

        $chatId = $telegramId;

        try {
            $delivery->deliver($broadcast, $bot, $chatId);

            $recipient->update(['status' => RecipientStatus::Sent->value, 'sent_at' => now()]);
            $broadcast->increment('sent');
        } catch (TelegramException $e) {
            if ($e->getCode() === 403) {
                // The user blocked the bot, or the account is gone. This bot sends them nothing more.
                $ledger->blocked($bot, $chatId);
                $this->close($recipient, $broadcast, RecipientStatus::Blocked, $e->getMessage());
            } else {
                $this->close($recipient, $broadcast, RecipientStatus::Failed, Redact::token($e->getMessage(), $bot->token));
            }
        } catch (Throwable $e) {
            $this->close($recipient, $broadcast, RecipientStatus::Failed, 'Could not send: '.Redact::token($e->getMessage(), $bot->token));
        }

        $service->settle($broadcast->id);
    }

    /**
     * The job gave up, for example after waiting a whole day for a paused bot. The recipient is closed as failed, so the
     * broadcast can still finish.
     */
    public function failed(?Throwable $e): void
    {
        $recipient = BroadcastRecipient::query()->find($this->recipientId);

        if ($recipient === null || $recipient->status !== RecipientStatus::Pending) {
            return;
        }

        $broadcast = Broadcast::query()->find($recipient->broadcast_id);

        if ($broadcast === null || $broadcast->status !== BroadcastStatus::Sending) {
            return;
        }

        $this->close($recipient, $broadcast, RecipientStatus::Failed, 'The message could not be sent within a day.');
        app(BroadcastService::class)->settle($broadcast->id);
    }

    private function close(BroadcastRecipient $recipient, Broadcast $broadcast, RecipientStatus $status, string $error): void
    {
        $recipient->update(['status' => $status->value, 'error' => mb_substr($error, 0, 255)]);

        $broadcast->increment($status === RecipientStatus::Blocked ? 'blocked' : 'failed');
    }
}
