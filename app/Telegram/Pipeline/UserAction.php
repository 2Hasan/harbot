<?php

declare(strict_types=1);

namespace App\Telegram\Pipeline;

use SergiX44\Nutgram\Nutgram;

/**
 * Whether the current update is something a user did: a message or a button press (§6).
 * Flood control and maintenance mode look at these only. Membership changes and edits pass through.
 */
final class UserAction
{
    public static function of(Nutgram $nutgram): bool
    {
        return $nutgram->message() !== null || $nutgram->callbackQuery() !== null;
    }
}
