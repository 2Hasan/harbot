<?php

declare(strict_types=1);

namespace App\Telegram\Updates;

use Illuminate\Contracts\Cache\Lock;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Redis;

/**
 * The per-chat queue of raw updates, ordered by update_id (D-008).
 *
 * Each chat has a Redis sorted set and a lock. Only the worker that holds the lock takes items from
 * the set. A worker re-checks the set after it releases the lock, so an update that arrives during
 * the release is not left behind.
 */
final class ChatUpdateQueue
{
    /** How long a chat lock lasts without renewal. It must be longer than the job timeout. */
    private const LOCK_SECONDS = 150;

    public function push(int $botId, string $chatKey, int $updateId, string $payload): void
    {
        Redis::zadd($this->key($botId, $chatKey), $updateId, $payload);
    }

    /**
     * The oldest waiting update's raw JSON, or null when the chat has nothing waiting.
     */
    public function next(int $botId, string $chatKey): ?string
    {
        $items = Redis::zrange($this->key($botId, $chatKey), 0, 0);

        return is_array($items) && isset($items[0]) && is_string($items[0]) ? $items[0] : null;
    }

    public function remove(int $botId, string $chatKey, string $payload): void
    {
        Redis::zrem($this->key($botId, $chatKey), $payload);
    }

    public function hasPending(int $botId, string $chatKey): bool
    {
        return (int) Redis::zcard($this->key($botId, $chatKey)) > 0;
    }

    public function clear(int $botId, string $chatKey): void
    {
        Redis::del($this->key($botId, $chatKey));
    }

    public function lock(int $botId, string $chatKey): Lock
    {
        return Cache::lock('telegram:chat-lock:'.$botId.':'.$chatKey, self::LOCK_SECONDS);
    }

    /**
     * Frees a chat's lock whoever holds it. Only for a worker that was stopped before it could release the lock itself.
     */
    public function forceRelease(int $botId, string $chatKey): void
    {
        $this->lock($botId, $chatKey)->forceRelease();
    }

    private function key(int $botId, string $chatKey): string
    {
        return 'telegram:chat-queue:'.$botId.':'.$chatKey;
    }
}
