<?php

declare(strict_types=1);

namespace App\Overview;

use App\Enums\BroadcastStatus;
use App\Enums\HealthStatus;
use App\Enums\UpdateResult;
use App\Filament\Pages\SystemHealthPage;
use App\Filament\Resources\Bots\BotResource;
use App\Filament\Resources\Broadcasts\BroadcastResource;
use App\Filament\Resources\Plugins\PluginResource;
use App\Filament\Resources\UpdateLogs\UpdateLogResource;
use App\Health\HealthCheck;
use App\Health\HealthChecks;
use App\Models\Bot;
use App\Models\Broadcast;
use App\Models\PluginTaskRun;
use App\Models\UpdateLog;
use Carbon\CarbonInterface;

/**
 * What the overview shows (§12, Pages): what needs attention first, then what the bots did in the last 24 hours.
 */
final class OverviewSummary
{
    private const WINDOW_HOURS = 24;

    private const TOP_COMMANDS = 5;

    /**
     * @return array{attention: list<AttentionItem>, updates: int, failed: int, commands: list<array{command: string, executions: int}>}
     */
    public function build(): array
    {
        $since = now()->subHours(self::WINDOW_HOURS);
        $failed = UpdateLog::query()
            ->where('result', UpdateResult::Failed)
            ->where('created_at', '>=', $since)
            ->count();

        return [
            'attention' => $this->attention($since, $failed),
            'updates' => UpdateLog::query()->where('created_at', '>=', $since)->count(),
            'failed' => $failed,
            'commands' => $this->commands($since),
        ];
    }

    /**
     * @return list<AttentionItem>
     */
    private function attention(CarbonInterface $since, int $failedUpdates): array
    {
        $items = [];

        $health = app(HealthChecks::class)->cached();

        if ($health !== null) {
            $problems = array_values(array_filter(
                $health['checks'],
                fn (HealthCheck $check): bool => $check->status !== HealthStatus::Ok,
            ));

            if ($problems !== []) {
                $failing = array_filter($problems, fn (HealthCheck $check): bool => $check->status === HealthStatus::Fail);

                $items[] = new AttentionItem(
                    __('overview.attention.health'),
                    count($problems),
                    SystemHealthPage::getUrl(),
                    $failing === [] ? 'warning' : 'danger',
                );
            }
        }

        if ($failedUpdates > 0) {
            $items[] = new AttentionItem(__('overview.attention.failed_updates'), $failedUpdates, UpdateLogResource::getUrl(), 'danger');
        }

        $failedTasks = PluginTaskRun::query()
            ->where('status', 'failed')
            ->where('ran_at', '>=', $since)
            ->count();

        if ($failedTasks > 0) {
            $items[] = new AttentionItem(__('overview.attention.failed_tasks'), $failedTasks, PluginResource::getUrl(), 'danger');
        }

        $maintenance = Bot::query()->where('in_maintenance', true)->count();

        if ($maintenance > 0) {
            $items[] = new AttentionItem(__('overview.attention.maintenance'), $maintenance, BotResource::getUrl(), 'warning');
        }

        $sending = Broadcast::query()->where('status', BroadcastStatus::Sending)->count();

        if ($sending > 0) {
            $items[] = new AttentionItem(__('overview.attention.broadcasts'), $sending, BroadcastResource::getUrl(), 'neutral');
        }

        return $items;
    }

    /**
     * The most used commands across every bot since the given time. Free text, buttons, and events are not commands.
     *
     * @return list<array{command: string, executions: int}>
     */
    private function commands(CarbonInterface $since): array
    {
        $rows = UpdateLog::query()
            ->selectRaw('command, count(*) as executions')
            ->where('created_at', '>=', $since)
            ->where('command', 'like', '/%')
            ->groupBy('command')
            ->orderByDesc('executions')
            ->orderBy('command')
            ->limit(self::TOP_COMMANDS)
            ->get();

        $commands = [];

        foreach ($rows as $row) {
            $command = $row->getAttribute('command');
            $executions = $row->getAttribute('executions');

            $commands[] = [
                'command' => is_string($command) ? $command : '',
                'executions' => is_numeric($executions) ? (int) $executions : 0,
            ];
        }

        return $commands;
    }
}
