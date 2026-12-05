<?php

declare(strict_types=1);

namespace App\Telegram\Outgoing;

use App\Enums\MessageSource;
use Closure;

/**
 * Which part of the system is sending right now (§5). The source is set around a plugin handler, a panel
 * reply, a broadcast, or a task, and the Guzzle middleware reads it when a send starts.
 *
 * It is a stack, so a nested send keeps the source of the outer work. Anything not set is a system message.
 */
final class OutgoingSource
{
    /** @var list<MessageSource> */
    private static array $stack = [];

    public static function current(): MessageSource
    {
        return self::$stack === [] ? MessageSource::System : self::$stack[array_key_last(self::$stack)];
    }

    /**
     * Runs the callback with the source set, and restores the previous source afterwards, even on failure.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public static function using(MessageSource $source, Closure $callback): mixed
    {
        self::$stack[] = $source;

        try {
            return $callback();
        } finally {
            array_pop(self::$stack);
        }
    }
}
