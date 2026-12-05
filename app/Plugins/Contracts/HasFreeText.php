<?php

declare(strict_types=1);

namespace App\Plugins\Contracts;

use App\Plugins\PluginContext;
use SergiX44\Nutgram\Nutgram;

/**
 * Free-text messages (§4). Only plugins that implement this, and that the owner opted in for the bot,
 * receive free text. Returning true stops the chain; an exception also counts as handled (D-012).
 */
interface HasFreeText
{
    public function onFreeText(string $text, Nutgram $bot, PluginContext $context): bool;
}
