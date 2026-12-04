<?php

namespace App\Telegram;

use Illuminate\Support\Facades\Cache;
use SergiX44\Nutgram\Configuration;
use SergiX44\Nutgram\Nutgram;

/**
 * Builds a Nutgram client for one bot. Each bot gets its own instance, so its token,
 * conversations and cache keys never mix with another bot's (§3).
 */
final class BotClientFactory
{
    public function make(string $token, ?string $username = null): Nutgram
    {
        return new Nutgram($token, new Configuration(
            botName: $username,
            clientTimeout: config()->integer('telegram.timeout', 10),
            clientOptions: config()->array('telegram.client_options', []),
            cache: Cache::store(),
        ));
    }
}
