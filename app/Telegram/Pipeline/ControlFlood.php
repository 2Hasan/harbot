<?php

declare(strict_types=1);

namespace App\Telegram\Pipeline;

use App\Operations\FloodControl;
use App\Operations\FloodDecision;
use App\Operations\OperatorSettings;
use App\Operations\RateLimitRecord;
use App\Plugins\PluginCall;
use App\Plugins\PluginNutgram;
use App\Telegram\Redact;
use App\Telegram\Updates\UpdateTrace;
use Illuminate\Support\Facades\Log;
use SergiX44\Nutgram\Nutgram;
use Throwable;

/**
 * Stage 4 of the update pipeline (§6). A user who sends too much in a minute is ignored for the bot's cooldown.
 *
 * The ignored message is still recorded, and marked as rate-limited. The user is told once when the cooldown starts, and only in a
 * private chat. The owner is exempt. Edits never reach this stage, because the stage before it skips them.
 */
final class ControlFlood
{
    public function __construct(
        private readonly FloodControl $flood,
        private readonly OperatorSettings $operator,
        private readonly RateLimitRecord $records,
    ) {}

    public function __invoke(Nutgram $nutgram, callable $next): void
    {
        $from = $nutgram->user();

        if (! $nutgram instanceof PluginNutgram || $nutgram->isSimulation() || $from === null || ! UserAction::of($nutgram) || $this->operator->isOwner($from->id)) {
            $next($nutgram);

            return;
        }

        $bot = $nutgram->bot();
        $decision = $this->flood->check($bot, $from->id);

        if ($decision === FloodDecision::Allowed) {
            $next($nutgram);

            return;
        }

        app(UpdateTrace::class)->skippedFor('flood');

        $this->records->mark($bot, $nutgram->update()?->toArray() ?? []);

        if ($decision === FloodDecision::Limited) {
            $this->records->countHit($bot, $from->id);
            $this->tellOnce($nutgram, $bot->token);
        }
    }

    private function tellOnce(PluginNutgram $nutgram, string $token): void
    {
        try {
            if ($nutgram->callbackQuery() !== null) {
                $nutgram->answerCallbackQuery(text: __('operations.flood.notice'));

                return;
            }

            if (PluginCall::isPrivateChat($nutgram)) {
                $nutgram->sendMessage(__('operations.flood.notice'));
            }
        } catch (Throwable $e) {
            Log::warning('Could not tell a user about the flood limit.', [
                'error' => Redact::token($e->getMessage(), $token),
            ]);
        }
    }
}
