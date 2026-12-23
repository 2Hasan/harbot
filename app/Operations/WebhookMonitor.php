<?php

declare(strict_types=1);

namespace App\Operations;

use App\Bots\BotManager;
use App\Enums\AlertType;
use App\Filament\Resources\Bots\BotResource;
use App\Models\Bot;
use App\Telegram\TelegramApiException;
use Carbon\CarbonInterface;

/**
 * Checks each active bot's webhook through Telegram's own status, and raises alerts (§6).
 *
 * An alert is raised for a new webhook error, and for a queue of waiting updates that is both above the threshold and
 * larger than at the previous check. A bot that cannot be reached is not alerted about here, since that is not a webhook failure.
 */
final class WebhookMonitor
{
    public function __construct(
        private readonly BotManager $bots,
        private readonly Alerts $alerts,
    ) {}

    public function check(Bot $bot): void
    {
        $previousError = $this->timestampOf($bot->webhook_last_error_at);
        $previousPending = $bot->webhook_pending_updates;

        try {
            $this->bots->checkWebhook($bot);
        } catch (TelegramApiException $e) {
            if ($e->tokenRejected) {
                $this->tokenRejected($bot, $e->getMessage());
            }

            return;
        }

        $bot->refresh();

        $error = $this->timestampOf($bot->webhook_last_error_at);

        if ($error !== null && $error !== $previousError) {
            $message = (string) $bot->webhook_last_error;
            $link = $this->alerts->link(BotResource::getUrl('view', ['record' => $bot]));

            $this->alerts->grouped(AlertType::Webhook, 'error:'.$bot->id, fn (int $count): string => __('operations.alerts.webhook_error', [
                'bot' => $this->label($bot),
                'count' => $count,
                'error' => $message,
            ]).$link);
        }

        $threshold = config()->integer('platform.alerts.pending_updates_threshold', 100);
        $pending = $bot->webhook_pending_updates;

        if ($pending >= $threshold && $pending > $previousPending) {
            $link = $this->alerts->link(BotResource::getUrl('view', ['record' => $bot]));

            $this->alerts->grouped(AlertType::Webhook, 'pending:'.$bot->id, fn (): string => __('operations.alerts.webhook_pending', [
                'bot' => $this->label($bot),
                'count' => $pending,
            ]).$link);
        }
    }

    private function timestampOf(mixed $value): ?int
    {
        return $value instanceof CarbonInterface ? $value->getTimestamp() : null;
    }

    private function label(Bot $bot): string
    {
        return $bot->username !== null ? '@'.$bot->username : $bot->name;
    }

    /**
     * Telegram refuses the bot's token, so the bot no longer receives or answers anything. The reason is kept where
     * the bot page, the bot list, and the health page show the last error, and the owner is told once.
     */
    private function tokenRejected(Bot $bot, string $reason): void
    {
        $bot->forceFill(['webhook_last_error' => $reason, 'webhook_last_error_at' => now(), 'webhook_checked_at' => now()])->save();

        $link = $this->alerts->link(BotResource::getUrl('view', ['record' => $bot]));

        $this->alerts->grouped(AlertType::Webhook, 'token:'.$bot->id, fn (): string => __('operations.alerts.token_rejected', [
            'bot' => $this->label($bot),
        ]).$link);
    }
}
