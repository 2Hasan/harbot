<?php

declare(strict_types=1);

namespace App\Filament\Plugins;

use App\Filament\Resources\Plugins\PluginResource;
use App\Models\Plugin;
use App\Plugins\PackageException;
use App\Plugins\PluginInstaller;
use App\Plugins\PluginSettings;
use App\Plugins\SettingField;
use Filament\Actions\Action;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Livewire\Component;

/**
 * The actions on a plugin, for its row in the list and for its own page (§12, Pages 3).
 */
final class PluginActions
{
    /**
     * The settings shared by every bot, such as an API key. Shown only when the plugin declares any.
     */
    public static function sharedSettings(): Action
    {
        return Action::make('shared_settings')
            ->label(__('plugins.panel.shared_settings'))
            ->color(fn (Plugin $record): string => PluginState::of($record) === PluginState::NEEDS_SETUP ? 'primary' : 'gray')
            ->visible(fn (Plugin $record): bool => $record->status === 'installed' && self::sharedFields($record) !== [])
            ->modalHeading(__('plugins.panel.shared_settings'))
            ->modalDescription(__('plugins.panel.shared_settings_help'))
            ->schema(fn (Plugin $record): array => SettingsForm::components(self::sharedFields($record), $record->settings ?? []))
            ->fillForm(fn (Plugin $record): array => app(PluginSettings::class)->formValues(self::sharedFields($record), $record->settings ?? []))
            ->action(function (Plugin $record, array $data, Action $action): void {
                SettingsForm::save(fn () => app(PluginSettings::class)->saveForPlugin($record, $data), $action);
            });
    }

    /**
     * Removes the plugin from every bot. Its tables and settings stay unless the owner chooses to delete them.
     * From the plugin's own page, it then returns to the list.
     */
    public static function uninstall(bool $backToList = false): Action
    {
        return Action::make('uninstall')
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
            ->action(function (Plugin $record, array $data, Component $livewire) use ($backToList): void {
                $dropData = (bool) ($data['drop_data'] ?? false);

                try {
                    app(PluginInstaller::class)->uninstall($record->slug, $dropData);
                } catch (PackageException $e) {
                    Notification::make()->danger()->title($e->getMessage())->send();

                    return;
                }

                $key = $dropData ? 'plugins.notifications.uninstalled_with_data' : 'plugins.notifications.uninstalled';

                Notification::make()->success()->title(__($key, ['name' => $record->name]))->send();

                if ($backToList) {
                    $livewire->redirect(PluginResource::getUrl('index'));
                }
            });
    }

    /**
     * @return list<SettingField>
     */
    private static function sharedFields(Plugin $record): array
    {
        return app(PluginSettings::class)->fieldsFor($record->slug, SettingField::SCOPE_PLUGIN);
    }
}
