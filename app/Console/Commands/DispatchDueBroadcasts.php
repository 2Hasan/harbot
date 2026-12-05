<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Broadcasts\BroadcastService;
use Illuminate\Console\Command;

/**
 * Starts the scheduled broadcasts that are due, and closes recipients whose worker stopped mid-send (§7).
 * Runs every minute from the scheduler.
 */
class DispatchDueBroadcasts extends Command
{
    protected $signature = 'broadcasts:dispatch-due';

    protected $description = 'Start the scheduled broadcasts that are due, and close recipients whose send never finished.';

    public function handle(BroadcastService $service): int
    {
        $started = $service->dispatchDue();
        $closed = $service->recoverStuck();

        $this->info("Started {$started} broadcast(s); closed {$closed} stuck recipient(s).");

        return self::SUCCESS;
    }
}
