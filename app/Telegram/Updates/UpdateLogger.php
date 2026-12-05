<?php

declare(strict_types=1);

namespace App\Telegram\Updates;

use App\Models\Bot;
use App\Models\UpdateLog;
use App\Telegram\Redact;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Writes one row to the update log for every update the bot processed (§8). The stored error and stack trace never contain the token.
 *
 * A failure to write is logged and forgotten. The log must never stop the bot from answering.
 */
final class UpdateLogger
{
    private const TRACE_LIMIT = 8000;

    /**
     * @param  array<mixed>  $update  The update as Telegram sent it.
     */
    public function record(Bot $bot, array $update, UpdateTrace $trace, ?int $telegramChatId, ?int $telegramUserId, int $durationMs): void
    {
        try {
            UpdateLog::query()->create([
                'bot_id' => $bot->id,
                'telegram_chat_id' => $telegramChatId,
                'telegram_user_id' => $telegramUserId,
                'plugin_slug' => $trace->plugin,
                'command' => self::commandOf($update),
                'result' => $trace->result,
                'note' => $trace->note,
                'duration_ms' => $durationMs,
                'error_class' => $trace->error === null ? null : $trace->error::class,
                'error_message' => $this->redacted($trace->error?->getMessage(), $bot),
                'trace' => $this->redacted($trace->error?->getTraceAsString(), $bot, self::TRACE_LIMIT),
                'created_at' => now(),
            ]);
        } catch (Throwable $e) {
            Log::warning('Could not write the update log.', [
                'bot_id' => $bot->id,
                'error' => Redact::token($e->getMessage(), $bot->token),
            ]);
        }
    }

    /**
     * What the update asked for: a command such as "/ping", or one of "(text)", "(button)", and "(event)" for the rest.
     *
     * @param  array<mixed>  $update
     */
    public static function commandOf(array $update): string
    {
        if (isset($update['callback_query'])) {
            return '(button)';
        }

        $message = $update['message'] ?? $update['edited_message'] ?? null;
        $text = is_array($message) && is_string($message['text'] ?? null) ? $message['text'] : null;

        if ($text === null) {
            return '(event)';
        }

        if (! str_starts_with($text, '/')) {
            return '(text)';
        }

        // "/ping@harbot_bot arg" is the command "/ping": the mention and the arguments are not part of it.
        $word = strtolower(explode(' ', $text, 2)[0]);

        return mb_substr('/'.Str::before(substr($word, 1), '@'), 0, 64);
    }

    private function redacted(?string $text, Bot $bot, int $limit = 2000): ?string
    {
        return $text === null ? null : mb_substr(Redact::token($text, $bot->token), 0, $limit);
    }
}
