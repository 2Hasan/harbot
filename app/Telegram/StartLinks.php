<?php

declare(strict_types=1);

namespace App\Telegram;

use App\Models\Bot;
use App\Models\BotUser;
use App\Models\StartLink;
use App\Models\TelegramUser;
use Illuminate\Support\Str;

/**
 * Start-link tracking (§9). A link's payload starts with "src_" so it never collides with a plugin's "{slug}_" payload.
 *
 * Only a user's first link counts as their source. A link that is opened later does not change it.
 */
final class StartLinks
{
    public const PREFIX = 'src_';

    /** Telegram allows 64 characters in a start payload, A-Z, a-z, 0-9, "_" and "-". */
    private const PAYLOAD_PATTERN = '/^src_[A-Za-z0-9_-]{1,60}$/';

    public static function isTrackingPayload(string $payload): bool
    {
        return preg_match(self::PAYLOAD_PATTERN, $payload) === 1;
    }

    /**
     * A new link with a random payload that no other link of the bot uses.
     */
    public function create(Bot $bot, string $name): StartLink
    {
        do {
            $payload = self::PREFIX.Str::lower(Str::random(8));
        } while (StartLink::query()->where('bot_id', $bot->id)->where('payload', $payload)->exists());

        return StartLink::query()->create([
            'bot_id' => $bot->id,
            'name' => $name,
            'payload' => $payload,
        ]);
    }

    /**
     * Records the link as the user's source, when it is their first. Nothing changes for an unknown link or a user the bot has not seen.
     */
    public function attribute(Bot $bot, ?int $telegramId, string $payload): void
    {
        if ($telegramId === null || ! self::isTrackingPayload($payload)) {
            return;
        }

        $link = StartLink::query()
            ->where('bot_id', $bot->id)
            ->where('payload', $payload)
            ->first();

        if ($link === null) {
            return;
        }

        BotUser::query()
            ->where('bot_id', $bot->id)
            ->whereNull('source_link_id')
            ->whereIn('telegram_user_id', TelegramUser::query()->select('id')->where('telegram_id', $telegramId))
            ->update(['source_link_id' => $link->id]);
    }
}
