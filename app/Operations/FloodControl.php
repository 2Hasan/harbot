<?php

declare(strict_types=1);

namespace App\Operations;

use App\Models\Bot;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Per-bot flood control on Laravel's rate limiter, backed by Redis (§6).
 *
 * A user who sends more than the bot's limit within a minute is ignored for the bot's cooldown. The counter and the
 * cooldown are separate keys, so the cooldown does not extend itself while it lasts.
 */
final class FloodControl
{
    private const WINDOW_SECONDS = 60;

    public function check(Bot $bot, int $telegramUserId): FloodDecision
    {
        $counter = 'flood:'.$bot->id.':'.$telegramUserId;
        $cooling = 'flood-cooling:'.$bot->id.':'.$telegramUserId;

        if (RateLimiter::tooManyAttempts($cooling, 1)) {
            return FloodDecision::Cooling;
        }

        if (RateLimiter::hit($counter, self::WINDOW_SECONDS) <= $bot->flood_limit) {
            return FloodDecision::Allowed;
        }

        // The limit was passed: the counting starts again after the cooldown.
        RateLimiter::clear($counter);
        RateLimiter::hit($cooling, max(1, $bot->flood_cooldown));

        return FloodDecision::Limited;
    }
}
