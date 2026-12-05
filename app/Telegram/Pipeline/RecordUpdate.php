<?php

declare(strict_types=1);

namespace App\Telegram\Pipeline;

use App\Conversations\IncomingRecorder;
use App\Plugins\PluginNutgram;
use App\Telegram\Redact;
use Illuminate\Support\Facades\Log;
use SergiX44\Nutgram\Nutgram;
use Throwable;

/**
 * Stage 1 of the update pipeline (§3, §5). Records the user, the chat, and the message of every update before anything else looks at it.
 *
 * A failure to record is logged without the token, and the update still goes on. A database problem must not stop the bot answering.
 */
final class RecordUpdate
{
    public function __construct(private readonly IncomingRecorder $recorder) {}

    public function __invoke(Nutgram $nutgram, callable $next): void
    {
        // A simulated turn is never recorded: no user, no conversation, and no statistic (§9).
        if ($nutgram instanceof PluginNutgram && ! $nutgram->isSimulation()) {
            $bot = $nutgram->bot();

            try {
                $this->recorder->record($bot, $nutgram->update()?->toArray() ?? []);
            } catch (Throwable $e) {
                Log::error('Could not record an update.', [
                    'bot_id' => $bot->id,
                    'error' => Redact::token($e->getMessage(), $bot->token),
                ]);
            }
        }

        $next($nutgram);
    }
}
