<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Until the owner account exists, every page leads to the installer (§11). The installer itself, the health check,
 * and Telegram's webhook stay open. The webhook is authenticated by its own secret header.
 */
final class RedirectUntilInstalled
{
    private const OPEN_PATHS = ['install', 'up', 'telegram/*'];

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->is(self::OPEN_PATHS) || User::query()->exists()) {
            return $next($request);
        }

        return redirect()->to('/install');
    }
}
