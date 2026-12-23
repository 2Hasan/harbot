<?php

declare(strict_types=1);

namespace App\Filament\Resources\Plugins\Schemas;

use App\Filament\Plugins\PluginState;
use App\Models\Plugin;
use App\Plugins\PluginRegistry;
use App\Plugins\PluginSettings;
use App\Plugins\SettingField;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\HtmlString;

/**
 * The plugin page: what the plugin does, from its README (§4).
 */
class PluginInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(['default' => 1, 'lg' => 3])
            ->components([
                Section::make(__('plugins.panel.readme'))
                    ->columnSpan(['default' => 1, 'lg' => 2])
                    ->schema([
                        TextEntry::make('readme')
                            ->hiddenLabel()
                            ->state(fn (Plugin $record): string => app(PluginRegistry::class)->readme($record->slug) ?? '—')
                            ->markdown()
                            // A README is in its author's language, whatever the panel's, so it takes the direction of its text.
                            ->extraAttributes(['dir' => 'auto']),
                    ]),
                Section::make(__('plugins.panel.details'))
                    ->columnSpan(1)
                    ->schema([
                        TextEntry::make('version')
                            ->label(__('plugins.panel.version')),
                        TextEntry::make('state')
                            ->label(__('plugins.panel.status'))
                            ->state(fn (Plugin $record): string => PluginState::of($record))
                            ->badge()
                            ->extraAttributes(['class' => 'hb-status'])
                            ->formatStateUsing(fn (string $state): string => PluginState::label($state))
                            ->color(fn (string $state): string => PluginState::color($state)),
                        TextEntry::make('shared_settings')
                            ->label(__('plugins.panel.shared_settings'))
                            ->state(fn (Plugin $record): string => self::sharedState($record)),
                        TextEntry::make('commands')
                            ->label(__('plugins.panel.commands'))
                            ->state(fn (Plugin $record): array => self::commands($record))
                            ->listWithLineBreaks()
                            ->placeholder('—'),
                    ]),
            ]);
    }

    /**
     * "Ready", "Needs setup", or "None" for a plugin without shared settings.
     */
    private static function sharedState(Plugin $record): string
    {
        $settings = app(PluginSettings::class);

        if ($settings->fieldsFor($record->slug, SettingField::SCOPE_PLUGIN) === []) {
            return __('plugins.panel.no_settings');
        }

        return $settings->missing($record, null, SettingField::SCOPE_PLUGIN) === []
            ? __('plugins.panel.ready')
            : __('plugins.panel.needs_setup');
    }

    /**
     * Each command with its description under it, as the bot's menu shows them. The command reads left to right and
     * the description in its own direction, in either language.
     *
     * @return list<HtmlString>
     */
    private static function commands(Plugin $record): array
    {
        $manifest = app(PluginRegistry::class)->manifest($record->slug);
        $lines = [];

        foreach ($manifest === null ? [] : $manifest->commands as $command => $description) {
            $lines[] = new HtmlString('<span class="hb-command"><code>/'.e($command).'</code><span>'.e($description).'</span></span>');
        }

        return $lines;
    }
}
