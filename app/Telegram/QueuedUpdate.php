<?php

declare(strict_types=1);

namespace App\Telegram;

use SergiX44\Nutgram\Nutgram;
use SergiX44\Nutgram\RunningMode\RunningMode;
use SergiX44\Nutgram\Telegram\Types\Common\Update;

/**
 * Runs exactly one update that the webhook or the poller already fetched.
 *
 * Nutgram's own webhook mode reads php://input. That is not available inside a queued job,
 * so the job hands the stored JSON to this running mode instead (§3).
 */
final readonly class QueuedUpdate implements RunningMode
{
    /**
     * @param  array<string, mixed>  $update
     */
    public function __construct(private array $update) {}

    public function processUpdates(Nutgram $bot): void
    {
        $bot->processUpdate($bot->getHydrator()->hydrate(Update::class, $this->update));
    }
}
