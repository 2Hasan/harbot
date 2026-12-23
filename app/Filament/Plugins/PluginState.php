<?php

declare(strict_types=1);

namespace App\Filament\Plugins;

use App\Models\Plugin;
use App\Plugins\PluginSettings;
use App\Plugins\SettingField;

/**
 * A plugin's state as the panel shows it: its status, or "needs setup" while a required shared setting is empty (§4).
 */
final class PluginState
{
    public const NEEDS_SETUP = 'needs_setup';

    public static function of(Plugin $plugin): string
    {
        if ($plugin->status === 'installed' && app(PluginSettings::class)->missing($plugin, null, SettingField::SCOPE_PLUGIN) !== []) {
            return self::NEEDS_SETUP;
        }

        return $plugin->status;
    }

    public static function label(string $state): string
    {
        return __('plugins.status.'.$state);
    }

    public static function color(string $state): string
    {
        return match ($state) {
            'installed' => 'success',
            'broken' => 'danger',
            self::NEEDS_SETUP => 'warning',
            default => 'gray',
        };
    }
}
