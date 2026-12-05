<?php

namespace App\Providers;

use App\Audit\AuditLogger;
use App\Plugins\PluginRegistry;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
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
        Event::listen(Login::class, fn (Login $event) => $this->audit()->record('login', $this->asModel($event->user)));
        Event::listen(Logout::class, fn (Logout $event) => $this->audit()->record('logout', $this->asModel($event->user)));
        Event::listen(Failed::class, fn (Failed $event) => $this->audit()->record('login_failed', null, [
            'guard' => $event->guard,
        ]));

        // Each installed plugin's namespace is loaded from its own src/ folder (§4, runtime loading).
        $this->app->make(PluginRegistry::class)->registerAutoloaders();
    }

    private function audit(): AuditLogger
    {
        return $this->app->make(AuditLogger::class);
    }

    /**
     * Only Eloquent models can be audit targets. Anything else is recorded without a target.
     */
    private function asModel(?Authenticatable $user): ?Model
    {
        return $user instanceof Model ? $user : null;
    }
}
