<?php

declare(strict_types=1);

namespace App\Broadcasts;

use App\Enums\MessageSource;
use App\Models\Bot;
use App\Models\Broadcast;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use SergiX44\Nutgram\Telegram\Exceptions\TelegramException;

/**
 * Delivers broadcast messages inside the bot's rate limit (§7).
 *
 * Telegram allows a bot about 30 messages a second. The limit set in config keeps headroom for replies to users.
 * A 429 is waited out and tried again, which is safe, because Telegram did not deliver a message it refused.
 */
final class BroadcastDelivery
{
    private const RATE_LIMIT_TRIES = 3;

    public function __construct(private readonly BroadcastSender $sender) {}

    /**
     * One broadcast message to one chat. When the photo has not been uploaded yet, one worker uploads it and stores the
     * file_id on the broadcast, and the others wait for that file_id. The photo is therefore uploaded once (§7).
     */
    public function deliver(Broadcast $broadcast, Bot $bot, int $chatId): void
    {
        $content = $broadcast->contentValue();

        if (! $content->hasPhoto() || $content->photoFileId !== null) {
            $this->attempt($bot, $content, $chatId, MessageSource::Broadcast);

            return;
        }

        Cache::lock('broadcast-photo:'.$broadcast->id, 60)->block(30, function () use ($broadcast, $bot, $chatId): void {
            $fresh = Broadcast::query()->findOrFail($broadcast->id);
            $content = $fresh->contentValue();

            if ($content->photoFileId !== null) {
                $this->attempt($bot, $content, $chatId, MessageSource::Broadcast);

                return;
            }

            $fileId = $this->attempt($bot, $content, $chatId, MessageSource::Broadcast);

            if ($fileId !== null) {
                $fresh->update(['content' => [...$fresh->content, 'photo_file_id' => $fileId]]);
            }
        });
    }

    /**
     * A test message to the operator's own chat. It keeps no file_id, so every test uploads the photo again.
     */
    public function test(Bot $bot, BroadcastContent $content, int $chatId): void
    {
        $this->attempt($bot, $content, $chatId, MessageSource::Panel);
    }

    /**
     * Sends once, waiting out a 429 up to the retry limit. Any other refusal is thrown at once.
     */
    private function attempt(Bot $bot, BroadcastContent $content, int $chatId, MessageSource $source): ?string
    {
        for ($try = 1; ; $try++) {
            $this->waitForSlot($bot->id);

            try {
                return $this->sender->send($bot, $content, $chatId, $source);
            } catch (TelegramException $e) {
                if ($e->getCode() !== 429 || $try >= self::RATE_LIMIT_TRIES) {
                    throw $e;
                }

                $retryAfter = $e->getParameter('retry_after', 1);

                sleep(max(1, min(60, is_numeric($retryAfter) ? (int) $retryAfter : 1)));
            }
        }
    }

    /**
     * Waits until the bot has a free slot in the current second. The limit is shared by every worker.
     */
    private function waitForSlot(int $botId): void
    {
        $perSecond = config()->integer('platform.broadcasts.per_second', 20);

        while (RateLimiter::attempt('broadcast-send:'.$botId, $perSecond, fn (): bool => true, 1) === false) {
            usleep(50_000);
        }
    }
}
