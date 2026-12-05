<?php

declare(strict_types=1);

namespace App\Plugins;

use Closure;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The table helper for plugin migrations (§4). Every table a plugin creates gets the prefix plugin_{slug}_
 * automatically. The migrator checks the result anyway, so a plugin that bypasses this helper is rolled back.
 */
final class PluginTable
{
    public static function prefix(string $slug): string
    {
        return 'plugin_'.$slug.'_';
    }

    public static function name(string $slug, string $table): string
    {
        return self::prefix($slug).$table;
    }

    /**
     * @param  Closure(Blueprint): void  $definition
     */
    public static function create(string $slug, string $table, Closure $definition): void
    {
        Schema::create(self::name($slug, $table), $definition);
    }

    public static function drop(string $slug, string $table): void
    {
        Schema::dropIfExists(self::name($slug, $table));
    }
}
