<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Stats\StatsRollup;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

/**
 * Rebuilds the daily statistics for the last completed days (§8). The scheduler runs it each morning, before the old
 * logs and messages are pruned. Counting back a few days repairs a day that a failed run missed.
 */
class RollupStats extends Command
{
    protected $signature = 'stats:rollup {--days=3 : How many completed days to rebuild, counting back from yesterday}';

    protected $description = 'Rebuild the daily statistics for the last completed days.';

    public function handle(StatsRollup $rollup): int
    {
        $days = max(1, (int) $this->option('days'));
        $today = CarbonImmutable::now($rollup->timeZone())->startOfDay();

        for ($back = $days; $back >= 1; $back--) {
            $rollup->store($today->subDays($back));
        }

        $this->info("Rebuilt the statistics of the last {$days} completed day(s).");

        return self::SUCCESS;
    }
}
