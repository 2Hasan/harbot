<?php

declare(strict_types=1);

namespace App\Telegram\Pipeline;

use App\Operations\OperatorSettings;
use App\Plugins\PluginCall;
use App\Plugins\PluginNutgram;
use App\Telegram\Redact;
use App\Telegram\Updates\UpdateTrace;
use Illuminate\Support\Facades\Log;
use SergiX44\Nutgram\Nutgram;
use Throwable;

/**
 * Stage 5 of the update pipeline (§6). While a bot is in maintenance, a user's message is answered with the maintenance
 * message and nothing is dispatched to the handlers or the plugins.
 *
 * The message was already recorded by the first stage. In a group chat the bot stays silent. The owner keeps using the bot.
 */
final class MaintenanceMode
{
    public function __construct(private readonly OperatorSettings $operator) {}

    public function __invoke(Nutgram $nutgram, callable $next): void
    {
        $from = $nutgram->user();

        if (! $nutgram instanceof PluginNutgram || ! UserAction::of($nutgram)) {
            $next($nutgram);

            return;
        }

        $bot = $nutgram->bot();

        if (! $bot->in_maintenance || ($from !== null && $this->operator->isOwner($from->id))) {
            $next($nutgram);

            return;
        }

        app(UpdateTrace::class)->skippedFor('maintenance');

        $this->answer($nutgram, $bot->maintenance_message, $bot->token);
    }

    private function defaultText(): string
    {
        $line = __('operations.maintenance.default');

        return is_string($line) ? $line : '';
    }

    private function answer(PluginNutgram $nutgram, ?string $custom, string $token): void
    {
        $text = is_string($custom) && trim($custom) !== '' ? $custom : $this->defaultText();

        try {
            if ($nutgram->callbackQuery() !== null) {
                // A button still gets an answer, so it stops spinning. The text is shown only in a private chat.
                $nutgram->answerCallbackQuery(text: PluginCall::isPrivateChat($nutgram) ? $text : null);

                return;
            }

            if (PluginCall::isPrivateChat($nutgram)) {
                $nutgram->sendMessage($text);
            }
        } catch (Throwable $e) {
            Log::warning('Could not send the maintenance message.', [
                'error' => Redact::token($e->getMessage(), $token),
            ]);
        }
    }
}
