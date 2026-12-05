<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\AlertType;
use App\Enums\HealthStatus;
use App\Filament\Pages\SystemHealthPage;
use App\Health\HealthChecks;
use App\Operations\Alerts;
use Illuminate\Console\Command;

/**
 * Runs the system health checks every five minutes (§8). Each check that fails raises an alert to the owner. Repeated failures
 * of one check are grouped, so the owner is not flooded.
 */
class CheckHealth extends Command
{
    protected $signature = 'health:check';

    protected $description = 'Run the system health checks, and alert the owner about each one that fails.';

    public function handle(HealthChecks $checks, Alerts $alerts): int
    {
        $failing = 0;

        foreach ($checks->run() as $check) {
            if ($check->status !== HealthStatus::Fail) {
                continue;
            }

            $failing++;

            $alerts->grouped(AlertType::Health, $check->key, fn (): string => __('insight.alerts.health', [
                'check' => $check->label,
                'detail' => $check->detail,
            ]).$alerts->link(SystemHealthPage::getUrl()));
        }

        $this->info($failing === 0 ? 'All health checks pass.' : "{$failing} health check(s) failing.");

        return self::SUCCESS;
    }
}
