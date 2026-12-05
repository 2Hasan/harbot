<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Conversations\MessageRetention;
use Illuminate\Console\Command;

/**
 * Deletes the messages older than the retention period. Scheduled daily (§5).
 */
class PruneMessages extends Command
{
    protected $signature = 'messages:prune';

    protected $description = 'Delete the messages older than the retention period';

    public function handle(MessageRetention $retention): int
    {
        $deleted = $retention->prune();

        $this->components->info(sprintf('Deleted %d messages older than %d days.', $deleted, $retention->days()));

        return self::SUCCESS;
    }
}
