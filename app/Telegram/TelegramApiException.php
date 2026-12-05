<?php

declare(strict_types=1);

namespace App\Telegram;

use RuntimeException;

/**
 * A failed call to the Telegram Bot API.
 *
 * The message is safe to show in the panel. The original exception is deliberately not kept,
 * because Guzzle's messages contain the request URL, which includes the bot token (§11).
 */
class TelegramApiException extends RuntimeException
{
    public static function invalidToken(): self
    {
        return new self(__('telegram.errors.invalid_token'));
    }

    public static function unreachable(): self
    {
        return new self(__('telegram.errors.unreachable'));
    }
}
