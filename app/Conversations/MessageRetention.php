<?php

declare(strict_types=1);

namespace App\Conversations;

use App\Settings\AppSettings;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * How long messages are kept (§5). The default is 90 days, set in the panel and pruned daily by the scheduler.
 *
 * Only messages are deleted. Users, chats, and tags stay, so a user's status and history counts are not lost.
 */
final class MessageRetention
{
    public const KEY = 'messages.retention_days';

    public const DEFAULT_DAYS = 90;

    public const MIN_DAYS = 1;

    public const MAX_DAYS = 3650;

    private const BATCH = 1000;

    public function __construct(private readonly AppSettings $settings) {}

    public function days(): int
    {
        $stored = $this->settings->get(self::KEY, self::DEFAULT_DAYS);

        return is_int($stored) && $stored >= self::MIN_DAYS && $stored <= self::MAX_DAYS
            ? $stored
            : self::DEFAULT_DAYS;
    }

    public function setDays(int $days): void
    {
        if ($days < self::MIN_DAYS || $days > self::MAX_DAYS) {
            throw new InvalidArgumentException(sprintf('Retention must be between %d and %d days.', self::MIN_DAYS, self::MAX_DAYS));
        }

        $this->settings->set(self::KEY, $days);
    }

    /**
     * Deletes the messages older than the retention period, in batches. Returns how many were deleted.
     */
    public function prune(): int
    {
        $cutoff = now()->subDays($this->days());
        $deleted = 0;

        do {
            $batch = DB::table('messages')
                ->whereIn('id', DB::table('messages')
                    ->select('id')
                    ->where('created_at', '<', $cutoff)
                    ->limit(self::BATCH))
                ->delete();

            $deleted += $batch;
        } while ($batch === self::BATCH);

        return $deleted;
    }
}
