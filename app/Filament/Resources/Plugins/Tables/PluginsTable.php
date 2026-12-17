<?php

declare(strict_types=1);

namespace App\Filament\Resources\Plugins\Tables;

use App\Filament\Resources\Plugins\PluginResource;
use App\Models\Plugin;
use App\Plugins\PackageException;
use App\Plugins\PluginInstaller;
use Filament\Actions\Action;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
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
                    ->badge()
                    ->extraAttributes(['class' => 'hb-status'])
                    ->formatStateUsing(fn (string $state): string => __('plugins.status.'.$state))
                    ->color(fn (string $state): string => match ($state) {
                        'installed' => 'success',
                        'broken' => 'danger',
                        default => 'gray',
                    }),
                TextColumn::make('broken_reason')
                    ->label(__('plugins.panel.reason'))
                    ->limit(60)
                    ->placeholder('—'),
            ])
            ->recordUrl(fn (Plugin $record): string => PluginResource::getUrl('view', ['record' => $record]))
            ->recordActions([
                Action::make('uninstall')
                    ->label(__('plugins.panel.uninstall'))
                    ->modalSubmitActionLabel(__('plugins.panel.uninstall'))
                    ->color('danger')
                    ->visible(fn (Plugin $record): bool => $record->status !== 'removed')
                    ->requiresConfirmation()
                    ->modalDescription(__('plugins.panel.uninstall_help'))
                    ->schema([
                        Toggle::make('drop_data')
                            ->label(__('plugins.panel.drop_data'))
                            ->default(false),
                    ])
                    ->action(function (Plugin $record, array $data): void {
                        $dropData = (bool) ($data['drop_data'] ?? false);

                        try {
                            app(PluginInstaller::class)->uninstall($record->slug, $dropData);
                        } catch (PackageException $e) {
                            Notification::make()->danger()->title($e->getMessage())->send();

                            return;
                        }

                        $key = $dropData ? 'plugins.notifications.uninstalled_with_data' : 'plugins.notifications.uninstalled';

                        Notification::make()->success()->title(__($key, ['name' => $record->name]))->send();
                    }),
            ])
            ->emptyStateHeading(__('plugins.panel.empty'))
            ->emptyStateDescription(__('plugins.panel.empty_help'));
    }
}
