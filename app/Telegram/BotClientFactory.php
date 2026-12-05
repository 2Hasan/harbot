<?php

namespace App\Telegram;

use App\Plugins\PluginNutgram;
use Illuminate\Support\Facades\Cache;
use SergiX44\Nutgram\Configuration;

/**
 * Builds a Nutgram client for one bot. Each bot gets its own instance, so its token, conversations, and
 * cache keys never mix with another bot's (§3). The instance is a PluginNutgram, so plugins can register on it (§4).
 */
final class BotClientFactory
{
    public function make(string $token, ?string $username = null): PluginNutgram
    {
        return new PluginNutgram($token, new Configuration(
            botName: $username,
            clientTimeout: config()->integer('telegram.timeout', 10),
            clientOptions: config()->array('telegram.client_options', []),
            cache: Cache::store(),
        ));
    }
}
