<?php

declare(strict_types=1);

namespace App\Audit;

/**
 * A browser's user agent as a person would say it: "Chrome, Windows". The full text stays in the log.
 */
final class Browser
{
    /** The order matters: Edge and Opera also call themselves Chrome, and Chrome also calls itself Safari. */
    private const BROWSERS = ['Edg' => 'Edge', 'OPR' => 'Opera', 'Firefox' => 'Firefox', 'Chrome' => 'Chrome', 'Safari' => 'Safari'];

    /** Android also calls itself Linux, and an iPhone also calls itself Mac OS. */
    private const SYSTEMS = ['Windows' => 'Windows', 'Android' => 'Android', 'iPhone' => 'iPhone', 'iPad' => 'iPad', 'Mac OS' => 'macOS', 'Linux' => 'Linux'];

    public static function name(?string $userAgent): ?string
    {
        if ($userAgent === null || trim($userAgent) === '') {
            return null;
        }

        $parts = array_filter([self::match($userAgent, self::BROWSERS), self::match($userAgent, self::SYSTEMS)]);

        return $parts === [] ? mb_substr($userAgent, 0, 40) : implode(__('app.list_separator'), $parts);
    }

    /**
     * @param  array<string, string>  $names
     */
    private static function match(string $userAgent, array $names): ?string
    {
        foreach ($names as $needle => $name) {
            if (str_contains($userAgent, $needle)) {
                return $name;
            }
        }

        return null;
    }
}
