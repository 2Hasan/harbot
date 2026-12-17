<?php

declare(strict_types=1);

namespace App\Providers;

use App\Audit\AuditLogger;
use App\Enums\AlertType;
use App\Filament\Support\PanelDefaults;
use App\Operations\Alerts;
use App\Plugins\PluginRegistry;
use App\Settings\GeneralSettings;
use App\Telegram\Updates\UpdateTrace;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\ServiceProvider;
use Laravel\Horizon\Events\LongWaitDetected;
use Spatie\Backup\Events\BackupHasFailed;
use Spatie\Backup\Events\BackupWasSuccessful;
use Spatie\Backup\Events\CleanupHasFailed;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // One trace serves a worker. Each update resets it, and the update log reads it (§8).
        $this->app->singleton(UpdateTrace::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // A lazy-loaded relation is an N+1 query. It fails in local and tests, so the query is eager-loaded there (§13).
        Model::preventLazyLoading(! $this->app->isProduction());

        // Sign-in, failed sign-in and sign-out are audited from the start (§8).
        Event::listen(Login::class, fn (Login $event) => $this->audit()->record('login', $this->asModel($event->user)));
        Event::listen(Logout::class, fn (Logout $event) => $this->audit()->record('logout', $this->asModel($event->user)));
        Event::listen(Failed::class, fn (Failed $event) => $this->audit()->record('login_failed', null, [
            'guard' => $event->guard,
        ]));

        // Alerts for what the owner should hear about (§6). Each kind is grouped, so a repeated failure sends one message.
        Event::listen(JobFailed::class, function (JobFailed $event): void {
            $name = $event->job->resolveName();
            $queue = $event->job->getQueue();

            $this->alerts()->grouped(AlertType::FailedJob, $name, fn (int $count): string => __('operations.alerts.failed_job', [
                'job' => $name,
                'queue' => $queue,
                'count' => $count,
            ]));
        });

        Event::listen(LongWaitDetected::class, function (LongWaitDetected $event): void {
            $queue = $event->queue;

            $this->alerts()->grouped(AlertType::QueueBacklog, $queue, fn (): string => __('operations.alerts.queue_backlog', [
                'queue' => $queue,
                'seconds' => $event->seconds,
            ]));
        });

        Event::listen([BackupHasFailed::class, CleanupHasFailed::class], function (): void {
            $this->alerts()->grouped(AlertType::Backup, 'backup', fn (): string => __('operations.alerts.backup_failed'));
        });

        // The time of the last good backup is read by the system health check (§8).
        Event::listen(BackupWasSuccessful::class, fn () => Cache::forever('backup:last_success', now()->toIso8601String()));

        PanelDefaults::register();

        // A queued job runs in the owner's language, as the panel and the bot do (D-097).
        Queue::before(fn () => $this->app->make(GeneralSettings::class)->applyLocale());

        // Each installed plugin's namespace is loaded from its own src/ folder (§4, runtime loading).
        $this->app->make(PluginRegistry::class)->registerAutoloaders();
    }

    private function audit(): AuditLogger
    {
        return $this->app->make(AuditLogger::class);
    }

    private function alerts(): Alerts
    {
        return $this->app->make(Alerts::class);
    }

    /**
     * Only Eloquent models can be audit targets. Anything else is recorded without a target.
     */
    private function asModel(?Authenticatable $user): ?Model
    {
        return $user instanceof Model ? $user : null;
    }
}
