<?php

declare(strict_types=1);

namespace App\Telegram\Pipeline;

use App\Enums\UserStatus;
use App\Models\Bot;
use App\Models\BotUser;
use App\Models\TelegramUser;
use App\Plugins\PluginNutgram;
use App\Telegram\Updates\UpdateTrace;
use SergiX44\Nutgram\Nutgram;

/**
 * Stage 2 of the update pipeline (§3, §5). A banned user is ignored by this bot: their update is recorded by
 * the stage before, but nothing is dispatched to the built-in handlers or to plugins. Nothing is sent back either.
 *
 * The ban applies to this bot only. Other bots still answer the user.
 */
final class SkipBannedUsers
{
    public function __invoke(Nutgram $nutgram, callable $next): void
    {
        $from = $nutgram->user();

        if ($nutgram instanceof PluginNutgram && $from !== null && $this->isBanned($nutgram->bot(), $from->id)) {
            app(UpdateTrace::class)->skippedFor('banned');

            return;
        }

        $next($nutgram);
    }

    private function isBanned(Bot $bot, int $telegramId): bool
    {
        return BotUser::query()
            ->where('bot_id', $bot->id)
            ->where('status', UserStatus::Banned->value)
            ->whereIn('telegram_user_id', TelegramUser::query()->select('id')->where('telegram_id', $telegramId))
            ->exists();
    }
}
