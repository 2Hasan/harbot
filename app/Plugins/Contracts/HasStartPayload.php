<?php

declare(strict_types=1);

namespace App\Plugins\Contracts;

use App\Plugins\PluginContext;
use SergiX44\Nutgram\Nutgram;

/**
 * Called for /start with a payload that begins with "{slug}_". The prefix is stripped (§4).
 */
interface HasStartPayload
{
    public function onStart(string $payload, Nutgram $bot, PluginContext $context): void;
}
