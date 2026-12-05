<?php

declare(strict_types=1);

namespace App\Telegram\Pipeline;

use App\Telegram\Updates\UpdateTrace;
use SergiX44\Nutgram\Nutgram;
use SergiX44\Nutgram\Telegram\Properties\UpdateType;

/**
 * Stage 1 of the update pipeline (§3). Edited messages are not dispatched to plugins.
 * Phase 6 records them in the conversation history before they are skipped.
 */
final class SkipEditedMessages
{
    public function __invoke(Nutgram $bot, callable $next): void
    {
        if ($bot->update()?->getType() === UpdateType::EDITED_MESSAGE) {
            app(UpdateTrace::class)->skippedFor('edited');

            return;
        }

        $next($bot);
    }
}
