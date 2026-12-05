<?php

declare(strict_types=1);

namespace App\Telegram;

use RuntimeException;
use Throwable;

/**
 * Removes bot tokens from text before it is logged (§11). Guzzle puts the request URL,
 * which contains the token, into its exception messages.
 */
final class Redact
{
    public static function token(string $text, string $token): string
    {
        return $token === '' ? $text : str_replace($token, '••••', $text);
    }

    /**
     * Reports a failure with its message cleaned of the token. The original exception is not logged.
     */
    public static function report(Throwable $e, string $token): void
    {
        report(new RuntimeException(sprintf(
            '%s: %s',
            $e::class,
            self::token($e->getMessage(), $token),
        )));
    }
}
