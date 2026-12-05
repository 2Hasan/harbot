<?php

declare(strict_types=1);

namespace App\Filament\Resources\Plugins\Schemas;

use App\Models\Plugin;
use App\Plugins\PluginRegistry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

/**
 * The plugin page: what the plugin does, from its README (§4).
 */
class PluginInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('plugins.panel.readme'))
                    ->schema([
                        TextEntry::make('readme')
                            ->hiddenLabel()
                            ->state(fn (Plugin $record): string => app(PluginRegistry::class)->readme($record->slug) ?? '—')
                            ->markdown(),
                    ]),
            ]);
    }
}
