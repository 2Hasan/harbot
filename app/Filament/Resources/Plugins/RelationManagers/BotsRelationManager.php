<?php

declare(strict_types=1);

namespace App\Filament\Resources\Plugins\RelationManagers;

use App\Models\Bot;
use App\Models\Plugin;
use App\Models\PluginAssignment;
use App\Plugins\PackageException;
use App\Plugins\PluginAssignments;
use App\Telegram\Username;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Which bots run this plugin (§4, the plugin page). The settings and free-text choices are on each bot's page.
 */
class BotsRelationManager extends RelationManager
{
    protected static string $relationship = 'bots';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('plugins.panel.bots_title');
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label(__('plugins.panel.name'))
                    ->description(fn (Bot $record): ?string => Username::display($record->username)),
                TextColumn::make('state')
                    ->label(__('plugins.panel.status'))
                    ->state(fn (Bot $record): string => $this->isOn($record) ? __('plugins.panel.on') : __('plugins.panel.off'))
                    ->badge()
                    ->extraAttributes(['class' => 'hb-status'])
                    ->color(fn (Bot $record): string => $this->isOn($record) ? 'success' : 'gray'),
                TextColumn::make('setup')
                    ->label(__('plugins.panel.settings'))
                    ->state(fn (Bot $record): string => $this->isReady($record) ? __('plugins.panel.ready') : __('plugins.panel.needs_setup'))
                    ->color(fn (Bot $record): string => $this->isReady($record) ? 'success' : 'warning'),
            ])
            ->recordActions([
                Action::make('toggle')
                    ->label(fn (Bot $record): string => $this->isOn($record) ? __('plugins.panel.disable') : __('plugins.panel.enable'))
                    ->color(fn (Bot $record): string => $this->isOn($record) ? 'gray' : 'primary')
                    ->action(function (Bot $record): void {
                        $assignments = app(PluginAssignments::class);
                        $plugin = $this->plugin();
                        $wasOn = $this->isOn($record);

                        try {
                            if ($wasOn) {
                                $assignments->disable($record, $plugin);
                            } else {
                                $assignments->enable($record, $plugin);
                            }
                        } catch (PackageException $e) {
                            Notification::make()->danger()->title($e->getMessage())->send();

                            return;
                        }

                        Notification::make()->success()->title($wasOn
                            ? __('plugins.notifications.disabled')
                            : __('plugins.notifications.enabled'))->send();
                    }),
            ]);
    }

    private function plugin(): Plugin
    {
        $owner = $this->getOwnerRecord();

        assert($owner instanceof Plugin);

        return $owner;
    }

    private function assignment(Bot $record): PluginAssignment
    {
        return PluginAssignment::query()
            ->where('bot_id', $record->id)
            ->where('plugin_id', $this->plugin()->id)
            ->first() ?? new PluginAssignment(['enabled' => false]);
    }

    private function isOn(Bot $record): bool
    {
        return $this->assignment($record)->enabled;
    }

    private function isReady(Bot $record): bool
    {
        $stored = $this->assignment($record)->settings ?? [];

        return app(PluginAssignments::class)->missingRequired($this->plugin()->slug, $stored) === [];
    }
}
