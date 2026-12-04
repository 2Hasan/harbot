<?php

namespace App\Providers;

use App\Audit\AuditLogger;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Sign-in, failed sign-in and sign-out are audited from the start (§8).
        Event::listen(Login::class, fn (Login $event) => $this->audit()->record('login', $event->user));
        Event::listen(Logout::class, fn (Logout $event) => $this->audit()->record('logout', $event->user));
        Event::listen(Failed::class, fn (Failed $event) => $this->audit()->record('login_failed', null, [
            'guard' => $event->guard,
        ]));
    }

    private function audit(): AuditLogger
    {
        return $this->app->make(AuditLogger::class);
    }
}
