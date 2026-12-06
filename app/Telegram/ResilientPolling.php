<?php

declare(strict_types=1);

namespace App\Telegram;

use Closure;
use GuzzleHttp\Exception\TransferException;
use SergiX44\Nutgram\Nutgram;
use SergiX44\Nutgram\RunningMode\RunningMode;
use SergiX44\Nutgram\Telegram\Exceptions\TelegramException;
use SergiX44\Nutgram\Telegram\Types\Common\Update;
use Throwable;

/**
 * Long polling for local development (`bot:poll`). It replaces Nutgram's polling loop, which has three faults:
 * on a restart it handles only the newest pending update and drops the rest, it moves the offset by the number of
 * updates instead of to the next update id (so a gap in the ids can handle an update twice), and it stops on the
 * first network timeout or flood-control refusal.
 *
 * Each update is handled once, in order: the offset is the id of the last update seen plus one. A network error or
 * a flood-control refusal waits and asks again for the same updates. Any other error stops the loop, so a revoked
 * token or a conflicting poller is still reported.
 */
final class ResilientPolling implements RunningMode
{
    /** Seconds to wait after a network error before asking again. */
    private const NETWORK_PAUSE = 3;

    /** Seconds to wait after a flood-control refusal that does not say how long. */
    private const DEFAULT_FLOOD_PAUSE = 5;

    /** The id of the next update to ask for. Null asks for everything Telegram still holds. */
    private ?int $offset = null;

    /**
     * @param  Closure(string): void  $report  Receives one line for each retry or failed update.
     * @param  Closure(int): void  $pause  Waits the given number of seconds.
     */
    public function __construct(
        private readonly Closure $report,
        private readonly Closure $pause,
    ) {}

    public function processUpdates(Nutgram $bot): void
    {
        // Runs until the process is stopped (Ctrl+C), so there is no end condition.
        for (; ;) {
            $this->pollOnce($bot);
        }
    }

    /**
     * One getUpdates call, then every update it returned, in order. A transient error is answered with a pause and no
     * change to the offset, so the same updates come back on the next call.
     */
    public function pollOnce(Nutgram $bot): void
    {
        $config = $bot->getConfig();

        try {
            $updates = $bot->getUpdates(
                offset: $this->offset,
                limit: $config->pollingLimit,
                timeout: $config->pollingTimeout,
                allowed_updates: $config->pollingAllowedUpdates,
            ) ?? [];
        } catch (TelegramException $e) {
            if ($e->getCode() !== 429) {
                throw $e;
            }

            $retryAfter = $e->getParameter('retry_after');
            $seconds = is_int($retryAfter) ? $retryAfter : self::DEFAULT_FLOOD_PAUSE;
            ($this->report)('Telegram asked to wait '.$seconds.' seconds before the next request.');
            ($this->pause)($seconds);

            return;
        } catch (TransferException $e) {
            ($this->report)('Network error, asking again in '.self::NETWORK_PAUSE.' seconds: '.$e->getMessage());
            ($this->pause)(self::NETWORK_PAUSE);

            return;
        }

        /** @var list<Update> $updates */
        foreach ($updates as $update) {
            $this->offset = $update->update_id + 1;
            $this->fire($bot, $update);
        }
    }

    /**
     * An error in one handler is reported and the next update still runs, as Nutgram does.
     */
    private function fire(Nutgram $bot, Update $update): void
    {
        try {
            $bot->processUpdate($update);
        } catch (Throwable $e) {
            ($this->report)('Update '.$update->update_id.' failed: '.$e::class.': '.$e->getMessage());
        } finally {
            $bot->clear();
        }
    }
}
