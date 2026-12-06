<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Settings\GeneralSettings;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sets the interface language for each web request, from the owner's setting (§12).
 */
final class ApplyInterfaceLocale
{
    public function __construct(private readonly GeneralSettings $general) {}

    public function handle(Request $request, Closure $next): Response
    {
        $this->general->applyLocale();

        return $next($request);
    }
}
