<?php

declare(strict_types=1);

namespace App\Models;

use App\Audit\AuditLogger;
use Database\Factories\UserFactory;
use Filament\Auth\MultiFactor\App\Concerns\InteractsWithAppAuthentication;
use Filament\Auth\MultiFactor\App\Concerns\InteractsWithAppAuthenticationRecovery;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthentication;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthenticationRecovery;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * The single owner account (§1, §11). There is no registration.
 * FilamentUser is implemented so that the panel is available outside the local environment too.
 */
#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token', 'app_authentication_secret', 'app_authentication_recovery_codes'])]
class User extends Authenticatable implements FilamentUser, HasAppAuthentication, HasAppAuthenticationRecovery
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, InteractsWithAppAuthentication, InteractsWithAppAuthenticationRecovery, Notifiable;

    /**
     * Changes to two-factor sign-in are audited (§8). The secret and the recovery codes are never written to the log.
     */
    protected static function booted(): void
    {
        static::updated(function (User $user): void {
            $audit = app(AuditLogger::class);

            if ($user->wasChanged('app_authentication_secret')) {
                $audit->record($user->app_authentication_secret === null ? 'user.two_factor_disabled' : 'user.two_factor_enabled', $user);

                return;
            }

            if ($user->wasChanged('app_authentication_recovery_codes')) {
                $audit->record('user.recovery_codes_regenerated', $user);
            }
        });
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return true;
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }
}
