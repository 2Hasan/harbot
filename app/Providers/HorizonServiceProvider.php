<?php

declare(strict_types=1);

namespace App\Providers;

use Illuminate\Support\Facades\Gate;
use Laravel\Horizon\Horizon;
use Laravel\Horizon\HorizonApplicationServiceProvider;

class HorizonServiceProvider extends HorizonApplicationServiceProvider
{
    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        parent::boot();

        // The dashboard is protected by the same admin login as the panel (§6).
        // Horizon's default lets everyone in the local environment in, so this check
        // replaces that default in every environment.
        Horizon::auth(fn ($request) => $request->user() !== null);

        // Horizon::routeSmsNotificationsTo('15556667777');
        // Horizon::routeMailNotificationsTo('example@example.com');
        // Horizon::routeSlackNotificationsTo('slack-webhook-url', '#channel');
    }

    /**
     * Register the Horizon gate.
     *
     * This gate determines who can access Horizon in non-local environments.
     */
    protected function gate(): void
    {
        // The single owner (§6). Any signed-in admin session may view Horizon; guests may not.
        Gate::define('viewHorizon', function ($user = null) {
            return $user !== null;
        });
    }
}
