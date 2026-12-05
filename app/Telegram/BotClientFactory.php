<?php

declare(strict_types=1);

namespace App\Telegram;

use App\Conversations\ConversationLedger;
use App\Conversations\OutgoingRecorder;
use App\Models\Bot;
use App\Plugins\PluginNutgram;
use App\Telegram\Outgoing\CaptureOutgoing;
use GuzzleHttp\HandlerStack;
use Illuminate\Support\Facades\Cache;
use SergiX44\Nutgram\Configuration;

/**
 * Builds a Nutgram client for one bot. Each bot gets its own instance, so its token, conversations, and
 * cache keys never mix with another bot's (§3). The instance is a PluginNutgram, so plugins can register on it (§4).
 *
 * A client built for a bot records what the bot sends (D-016). Clients built without a bot, such as the ones for
 * adding a token, send nothing that is recorded.
 */
final class BotClientFactory
{
    public function __construct(
        private readonly OutgoingRecorder $recorder,
        private readonly ConversationLedger $ledger,
    ) {}

    public function make(string $token, ?string $username = null, ?Bot $bot = null): PluginNutgram
    {
        $options = config()->array('telegram.client_options', []);

        if ($bot !== null) {
            $options['handler'] = $this->capturingStack($bot, $options['handler'] ?? null);
        }

        return new PluginNutgram($token, new Configuration(
            botName: $username,
            clientTimeout: config()->integer('telegram.timeout', 10),
            clientOptions: $options,
            cache: Cache::store(),
        ));
    }

    /**
     * The Guzzle stack with the capture middleware on top. A stack given in the configuration (the tests set one) is
     * kept, so the middleware runs over whatever transport it provides.
     *
     * @return callable The stack is callable, and Guzzle takes a callable as its handler.
     */
    private function capturingStack(Bot $bot, mixed $handler): callable
    {
        $stack = $handler instanceof HandlerStack
            ? new HandlerStack($handler->resolve())
            : HandlerStack::create(is_callable($handler) ? $handler : null);

        $stack->push(new CaptureOutgoing($bot, $this->recorder, $this->ledger));

        return $stack;
    }
}
