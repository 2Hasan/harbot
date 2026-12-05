<?php

declare(strict_types=1);

namespace App\Operations;

use App\Enums\AlertType;
use App\Enums\MessageSource;
use App\Telegram\BotClientFactory;
use App\Telegram\Outgoing\OutgoingSource;
use App\Telegram\Redact;
use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Sends alerts to the owner through the alerts bot (§6).
 *
 * An alert that cannot be sent (the alerts bot is paused, Telegram refuses, or nothing is set up) is written to the log
 * instead, with the reason. Alerts of one kind can be grouped, so a failure that repeats sends one message, not many.
 */
final class Alerts
{
    public function __construct(
        private readonly OperatorSettings $operator,
        private readonly BotClientFactory $clients,
    ) {}

    /**
     * Sends one alert. Returns true when Telegram accepted it.
     */
    public function send(AlertType $type, string $text): bool
    {
        if (! $this->operator->alertTypeEnabled($type)) {
            return false;
        }

        return $this->deliver($type->value, $text);
    }

    /**
     * Sends the test alert, whether or not its kind is switched on, so the owner can check the channel.
     */
    public function test(): bool
    {
        return $this->deliver('test', __('operations.alerts.test'));
    }

    private function deliver(string $kind, string $text): bool
    {
        $owner = $this->operator->ownerTelegramId();
        $bot = $this->operator->alertsBot();

        if ($owner === null || $bot === null) {
            Log::info('Alert not sent: the alerts bot or the owner is not set.', ['type' => $kind]);

            return false;
        }

        if (! $bot->isActive()) {
            return $this->fallback($kind, $text, 'the alerts bot is not active');
        }

        try {
            OutgoingSource::using(MessageSource::System, fn (): mixed => $this->clients
                ->make($bot->token, $bot->username, $bot)
                ->sendMessage($text, chat_id: $owner));

            return true;
        } catch (Throwable $e) {
            return $this->fallback($kind, $text, Redact::token($e->getMessage(), $bot->token));
        }
    }

    /**
     * Groups repeated alerts of one kind. At most one is sent per key in the window. It carries how many times the
     * failure happened since the previous alert. Failures inside the window are counted, not sent.
     *
     * @param  Closure(int): string  $text
     */
    public function grouped(AlertType $type, string $key, Closure $text): void
    {
        $window = config()->integer('platform.alerts.group_seconds', 600);
        $pending = 'alerts:pending:'.$type->value.':'.$key;

        Cache::add($pending, 0, 86400);
        Cache::increment($pending);

        if (! Cache::add('alerts:sent:'.$type->value.':'.$key, true, $window)) {
            return;
        }

        $count = Cache::pull($pending, 1);

        $this->send($type, $text(is_int($count) ? $count : 1));
    }

    /**
     * The line that points to the panel page the alert is about, as an absolute address.
     */
    public function link(string $path): string
    {
        return "\n".__('operations.alerts.link', ['url' => url($path)]);
    }

    private function fallback(string $kind, string $text, string $reason): bool
    {
        Log::warning('Alert not delivered by Telegram. It is written to the log instead.', [
            'type' => $kind,
            'reason' => $reason,
            'alert' => $text,
        ]);

        return false;
    }
}
