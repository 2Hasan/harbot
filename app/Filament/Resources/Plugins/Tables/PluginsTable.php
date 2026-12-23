<?php

declare(strict_types=1);

namespace App\Filament\Resources\Plugins\Tables;

use App\Filament\Plugins\PluginActions;
use App\Filament\Plugins\PluginState;
use App\Filament\Resources\Plugins\PluginResource;
use App\Models\Plugin;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class PluginsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label(__('plugins.panel.name'))
                    ->description(fn (Plugin $record): string => $record->slug)
                    ->searchable(),
                TextColumn::make('version')
                    ->label(__('plugins.panel.version')),
                TextColumn::make('status')
                    ->label(__('plugins.panel.status'))
                    ->state(fn (Plugin $record): string => PluginState::of($record))
                    ->badge()
                    ->extraAttributes(['class' => 'hb-status'])
                    ->formatStateUsing(fn (string $state): string => PluginState::label($state))
                    ->color(fn (string $state): string => PluginState::color($state)),
                TextColumn::make('broken_reason')
                    ->label(__('plugins.panel.reason'))
                    ->limit(60)
                    ->placeholder('—'),
            ])
            ->recordUrl(fn (Plugin $record): string => PluginResource::getUrl('view', ['record' => $record]))
            ->recordActions([
                PluginActions::uninstall(),
            ])
            ->emptyStateHeading(__('plugins.panel.empty'))
            ->emptyStateDescription(__('plugins.panel.empty_help'));
    }
}
