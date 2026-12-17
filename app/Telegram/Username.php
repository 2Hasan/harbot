<?php

declare(strict_types=1);

namespace App\Telegram;

/**
 * A Telegram username as the panel shows it: "@name".
 *
 * In Arabic text the "@" would jump to the other end of the name, because a sign on its own takes the direction of the text
 * around it. An invisible left-to-right mark before it keeps it in its place.
 */
final class Username
{
    private const LEFT_TO_RIGHT_MARK = "\u{200E}";

    public static function display(?string $username): ?string
    {
        return $username === null || $username === '' ? null : self::LEFT_TO_RIGHT_MARK.'@'.$username;
    }
}
