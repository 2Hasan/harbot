<?php

namespace App\Telegram;

use App\Models\Bot;
use App\Telegram\Pipeline\SkipEditedMessages;
use SergiX44\Nutgram\Nutgram;

/**
 * Builds the Nutgram instance that processes updates for one bot: the pipeline middleware and the
 * built-in handlers (§3). Plugin handlers join here in phase 3.
 */
final class BotRuntime
{
    /**
     * The pipeline stages, in order. Later phases add the user, flood, and maintenance stages (§3).
     *
     * @var list<class-string>
     */
    public const PIPELINE = [
        SkipEditedMessages::class,
    ];

    public function __construct(private readonly BotClientFactory $clients) {}

    public function make(Bot $bot): Nutgram
    {
        $nutgram = $this->clients->make($bot->token, $bot->username);

        foreach (self::PIPELINE as $stage) {
            $nutgram->middleware($stage);
        }

        BuiltInHandlers::register($nutgram);

        return $nutgram;
    }
}
