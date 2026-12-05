<?php

namespace App\Plugins;

use App\Enums\MessageSource;
use App\Models\Bot;
use App\Telegram\Outgoing\OutgoingSource;
use App\Telegram\Redact;
use Closure;
use Illuminate\Support\Facades\Log;
use SergiX44\Nutgram\Nutgram;
use SergiX44\Nutgram\Telegram\Properties\ChatType;
use Throwable;

/**
 * Runs one plugin handler with its context, and contains what goes wrong in it (§3, §4).
 *
 * A failure is logged without the token, and in a private chat the user gets a short Arabic notice.
 * It does not reach the worker or the other plugins. A callback that the handler left unanswered is
 * answered here with a notice, so the button stops spinning.
 */
final class PluginCall
{
    /**
     * @param  Closure(PluginContext): mixed  $handler
     * @return bool true when the handler returned true, or failed (a failure counts as handled, D-012)
     */
    public static function run(string $slug, Bot $bot, PluginNutgram $nutgram, Closure $handler): bool
    {
        $context = new PluginContext($bot, $slug, $nutgram);
        $isCallback = $nutgram->callbackQuery() !== null;
        $handled = false;

        $nutgram->resetCallbackAnswer();

        try {
            // Everything the handler sends is recorded as sent by a plugin (§5).
            $handled = OutgoingSource::using(MessageSource::Plugin, fn (): mixed => $handler($context)) === true;
        } catch (Throwable $e) {
            $handled = true;
            self::fail($slug, $bot, $nutgram, $e);
        }

        if ($isCallback && ! $nutgram->callbackAnswered()) {
            self::answerCallbackNotice($nutgram);
        }

        return $handled;
    }

    public static function isPrivateChat(Nutgram $nutgram): bool
    {
        $type = $nutgram->chat()?->type;

        return ($type instanceof ChatType ? $type->value : $type) === 'private';
    }

    private static function fail(string $slug, Bot $bot, PluginNutgram $nutgram, Throwable $e): void
    {
        Log::error(sprintf(
            'Plugin %s failed: %s: %s',
            $slug,
            $e::class,
            Redact::token($e->getMessage(), $bot->token),
        ), ['bot_id' => $bot->id, 'plugin' => $slug]);

        if (! self::isPrivateChat($nutgram)) {
            return;
        }

        try {
            $nutgram->sendMessage(__('telegram.replies.plugin_failed'));
        } catch (Throwable) {
            Log::warning('Could not send the plugin failure notice.', ['bot_id' => $bot->id, 'plugin' => $slug]);
        }
    }

    private static function answerCallbackNotice(PluginNutgram $nutgram): void
    {
        try {
            $nutgram->answerCallbackQuery(text: __('telegram.replies.callback_failed'));
        } catch (Throwable) {
            Log::warning('Could not answer the callback query.');
        }
    }
}
