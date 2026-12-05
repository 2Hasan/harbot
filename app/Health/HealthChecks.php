<?php

declare(strict_types=1);

namespace App\Health;

use App\Enums\BotStatus;
use App\Enums\HealthStatus;
use App\Models\Bot;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Schema;
use Laravel\Horizon\Contracts\MasterSupervisorRepository;
use Throwable;

/**
 * The system's own health (§8): Horizon, the scheduler, Redis, the database, disk space, failed jobs, the last backup,
 * and each active bot's webhook. The results are kept for the panel, and a failing check raises an alert.
 */
final class HealthChecks
{
    public const CACHE_KEY = 'health:checks';

    /** The scheduler runs a heartbeat every minute, so three minutes without one is a stopped scheduler. */
    private const SCHEDULER_STALE_SECONDS = 180;

    /** A backup older than this is a warning, and older than the failure threshold is a failure (hours). */
    private const BACKUP_WARNING_HOURS = 26;

    private const BACKUP_FAILURE_HOURS = 48;

    /**
     * Runs every check, keeps the results for the panel, and returns them.
     *
     * @return list<HealthCheck>
     */
    public function run(): array
    {
        $checks = [
            $this->horizon(),
            $this->scheduler(),
            $this->redis(),
            $this->database(),
            $this->disk(),
            $this->failedJobs(),
            $this->backup(),
            ...$this->webhooks(),
        ];

        Cache::forever(self::CACHE_KEY, [
            'checked_at' => now()->toIso8601String(),
            'checks' => array_map(fn (HealthCheck $check): array => $check->toArray(), $checks),
        ]);

        return $checks;
    }

    /**
     * The results of the last run and when it happened. Null when no check has run yet.
     *
     * @return array{checked_at: CarbonImmutable, checks: list<HealthCheck>}|null
     */
    public function cached(): ?array
    {
        $stored = Cache::get(self::CACHE_KEY);

        if (! is_array($stored) || ! is_string($stored['checked_at'] ?? null)) {
            return null;
        }

        $rows = is_array($stored['checks'] ?? null) ? $stored['checks'] : [];

        return [
            'checked_at' => CarbonImmutable::parse($stored['checked_at']),
            'checks' => array_values(array_map(
                fn (mixed $row): HealthCheck => HealthCheck::fromArray(is_array($row) ? $row : []),
                $rows,
            )),
        ];
    }

    private function horizon(): HealthCheck
    {
        try {
            $running = collect(app(MasterSupervisorRepository::class)->all())
                ->where('status', 'running')
                ->count();
        } catch (Throwable) {
            return $this->check('horizon', HealthStatus::Fail, __('insight.health.details.horizon_unknown'));
        }

        return $running > 0
            ? $this->check('horizon', HealthStatus::Ok, __('insight.health.details.horizon_running', ['count' => $running]))
            : $this->check('horizon', HealthStatus::Fail, __('insight.health.details.horizon_down'));
    }

    private function scheduler(): HealthCheck
    {
        $last = Cache::get('scheduler:last_run');

        if (! is_string($last)) {
            return $this->check('scheduler', HealthStatus::Fail, __('insight.health.details.scheduler_never'));
        }

        $seconds = (int) CarbonImmutable::parse($last)->diffInSeconds(now());

        if ($seconds <= self::SCHEDULER_STALE_SECONDS) {
            return $this->check('scheduler', HealthStatus::Ok, __('insight.health.details.scheduler_ok', ['seconds' => $seconds]));
        }

        return $this->check('scheduler', HealthStatus::Fail, __('insight.health.details.scheduler_stale', ['minutes' => intdiv($seconds, 60)]));
    }

    private function redis(): HealthCheck
    {
        try {
            Redis::connection()->ping();
        } catch (Throwable $e) {
            return $this->check('redis', HealthStatus::Fail, __('insight.health.details.unreachable', ['error' => mb_substr($e->getMessage(), 0, 120)]));
        }

        return $this->check('redis', HealthStatus::Ok, __('insight.health.details.connected'));
    }

    private function database(): HealthCheck
    {
        try {
            DB::select('select 1');
        } catch (Throwable $e) {
            return $this->check('database', HealthStatus::Fail, __('insight.health.details.unreachable', ['error' => mb_substr($e->getMessage(), 0, 120)]));
        }

        return $this->check('database', HealthStatus::Ok, __('insight.health.details.connected'));
    }

    private function disk(): HealthCheck
    {
        $total = disk_total_space(storage_path());
        $free = disk_free_space(storage_path());

        if ($total === false || $free === false || $total <= 0) {
            return $this->check('disk', HealthStatus::Fail, __('insight.health.details.disk_unknown'));
        }

        $percent = (int) floor($free / $total * 100);

        return match (true) {
            $percent >= 15 => $this->check('disk', HealthStatus::Ok, __('insight.health.details.disk_ok', ['percent' => $percent])),
            $percent >= 5 => $this->check('disk', HealthStatus::Warning, __('insight.health.details.disk_low', ['percent' => $percent])),
            default => $this->check('disk', HealthStatus::Fail, __('insight.health.details.disk_low', ['percent' => $percent])),
        };
    }

    private function failedJobs(): HealthCheck
    {
        $count = Schema::hasTable('failed_jobs') ? (int) DB::table('failed_jobs')->count() : 0;

        return $count === 0
            ? $this->check('failed_jobs', HealthStatus::Ok, __('insight.health.details.failed_jobs_none'))
            : $this->check('failed_jobs', HealthStatus::Warning, __('insight.health.details.failed_jobs_some', ['count' => $count]));
    }

    private function backup(): HealthCheck
    {
        $last = Cache::get('backup:last_success');

        if (! is_string($last)) {
            return $this->check('backup', HealthStatus::Warning, __('insight.health.details.backup_never'));
        }

        $at = CarbonImmutable::parse($last);
        $hours = (int) $at->diffInHours(now());

        if ($hours <= self::BACKUP_WARNING_HOURS) {
            return $this->check('backup', HealthStatus::Ok, __('insight.health.details.backup_ok', [
                'time' => $at->timezone(config()->string('platform.stats.time_zone', 'UTC'))->format('Y-m-d H:i'),
            ]));
        }

        return $this->check(
            'backup',
            $hours <= self::BACKUP_FAILURE_HOURS ? HealthStatus::Warning : HealthStatus::Fail,
            __('insight.health.details.backup_old', ['hours' => self::BACKUP_WARNING_HOURS]),
        );
    }

    /**
     * One check per active bot. An error from Telegram in the last day fails it, and a long queue of waiting updates warns.
     *
     * @return array<int, HealthCheck>
     */
    private function webhooks(): array
    {
        $threshold = config()->integer('platform.alerts.pending_updates_threshold', 100);

        return Bot::query()
            ->where('status', BotStatus::Active)
            ->orderBy('name')
            ->get()
            ->map(function (Bot $bot) use ($threshold): HealthCheck {
                $key = 'webhook:'.$bot->id;
                $label = __('insight.health.checks.webhook', ['bot' => $bot->name]);

                $lastError = $bot->webhook_last_error_at === null ? null : CarbonImmutable::parse((string) $bot->webhook_last_error_at);

                if ($lastError !== null && $lastError->isAfter(now()->subDay())) {
                    return new HealthCheck($key, $label, HealthStatus::Fail, __('insight.health.details.webhook_error', [
                        'error' => mb_substr((string) $bot->webhook_last_error, 0, 200),
                    ]));
                }

                if ((int) $bot->webhook_pending_updates > $threshold) {
                    return new HealthCheck($key, $label, HealthStatus::Warning, __('insight.health.details.webhook_pending', [
                        'count' => (int) $bot->webhook_pending_updates,
                    ]));
                }

                return new HealthCheck($key, $label, HealthStatus::Ok, __('insight.health.details.webhook_ok'));
            })
            ->values()
            ->all();
    }

    private function check(string $key, HealthStatus $status, string $detail): HealthCheck
    {
        return new HealthCheck($key, __('insight.health.checks.'.$key), $status, $detail);
    }
}
