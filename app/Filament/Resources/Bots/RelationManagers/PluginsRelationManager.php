<?php

declare(strict_types=1);

namespace App\Filament\Resources\Bots\RelationManagers;

use App\Filament\Plugins\SettingsForm;
use App\Models\Bot;
use App\Models\Plugin;
use App\Models\PluginAssignment;
use App\Plugins\PackageException;
use App\Plugins\PluginAssignments;
use App\Plugins\PluginSettings;
use App\Plugins\SettingField;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * The bot's plugins: each installed plugin with its toggle, its settings, and its free-text place (§4).
 */
class PluginsRelationManager extends RelationManager
{
    protected static string $relationship = 'plugins';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('plugins.panel.bot_title');
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('plugins.status', 'installed'))
            ->columns([
                TextColumn::make('name')
                    ->label(__('plugins.panel.name'))
                    ->description(fn (Plugin $record): string => $record->slug),
                TextColumn::make('state')
                    ->label(__('plugins.panel.status'))
                    ->state(fn (Plugin $record): string => $this->isOn($record) ? __('plugins.panel.on') : __('plugins.panel.off'))
                    ->badge()
                    ->extraAttributes(['class' => 'hb-status'])
                    ->color(fn (Plugin $record): string => $this->isOn($record) ? 'success' : 'gray'),
                TextColumn::make('setup')
                    ->label(__('plugins.panel.settings'))
                    ->state(fn (Plugin $record): string => $this->isReady($record) ? __('plugins.panel.ready') : __('plugins.panel.needs_setup'))
                    ->color(fn (Plugin $record): string => $this->isReady($record) ? 'success' : 'warning'),
                TextColumn::make('free_text')
                    ->label(__('plugins.panel.free_text'))
                    ->state(fn (Plugin $record): string => $this->assignment($record)->free_text ? __('plugins.panel.on') : __('plugins.panel.off'))
                    ->badge()
                    ->extraAttributes(['class' => 'hb-status'])
                    ->color(fn (Plugin $record): string => $this->assignment($record)->free_text ? 'success' : 'gray'),
            ])
            ->recordActions([
                Action::make('toggle')
                    ->label(fn (Plugin $record): string => $this->isOn($record) ? __('plugins.panel.disable') : __('plugins.panel.enable'))
                    ->color(fn (Plugin $record): string => $this->isOn($record) ? 'gray' : 'primary')
                    ->action(function (Plugin $record): void {
                        $assignments = app(PluginAssignments::class);

                        $this->perform(
                            fn () => $this->isOn($record)
                                ? $assignments->disable($this->bot(), $record)
                                : $assignments->enable($this->bot(), $record),
                            $this->isOn($record) ? __('plugins.notifications.disabled') : __('plugins.notifications.enabled'),
                        );
                    }),
                Action::make('settings')
                    ->label(__('plugins.panel.settings'))
                    ->visible(fn (Plugin $record): bool => $this->botFields($record) !== [])
                    ->modalHeading(fn (Plugin $record): string => __('plugins.panel.settings_of', ['name' => $record->name]))
                    ->schema(fn (Plugin $record): array => SettingsForm::components($this->botFields($record), $this->assignment($record)->settings ?? []))
                    ->fillForm(fn (Plugin $record): array => app(PluginSettings::class)->formValues($this->botFields($record), $this->assignment($record)->settings ?? []))
                    ->action(function (Plugin $record, array $data, Action $action): void {
                        SettingsForm::save(fn () => app(PluginSettings::class)->saveForBot($this->bot(), $record, $data), $action);
                    }),
                Action::make('free_text')
                    ->label(__('plugins.panel.free_text'))
                    ->schema([
                        Toggle::make('on')
                            ->label(__('plugins.panel.free_text'))
                            ->default(false),
                        TextInput::make('priority')
                            ->label(__('plugins.panel.priority'))
                            ->numeric()
                            ->minValue(0)
                            ->maxValue(999)
                            ->default(100)
                            ->required(),
                    ])
                    ->fillForm(fn (Plugin $record): array => [
                        'on' => $this->assignment($record)->free_text,
                        'priority' => $this->assignment($record)->free_text_priority,
                    ])
                    ->action(function (Plugin $record, array $data): void {
                        $this->perform(
                            fn () => app(PluginAssignments::class)->setFreeText(
                                $this->bot(),
                                $record,
                                (bool) ($data['on'] ?? false),
                                (int) ($data['priority'] ?? 100),
                            ),
                            __('plugins.notifications.free_text_saved'),
                        );
                    }),
            ]);
    }

    private function bot(): Bot
    {
        $owner = $this->getOwnerRecord();

        assert($owner instanceof Bot);

        return $owner;
    }

    private function assignment(Plugin $record): PluginAssignment
    {
        return PluginAssignment::query()
            ->where('bot_id', $this->bot()->id)
            ->where('plugin_id', $record->id)
            ->first() ?? new PluginAssignment(['enabled' => false, 'free_text' => false, 'free_text_priority' => 100]);
    }

    private function isOn(Plugin $record): bool
    {
        return $this->assignment($record)->enabled;
    }

    /**
     * Whether every required setting has a value, so the plugin can be turned on.
     */
    private function isReady(Plugin $record): bool
    {
        return app(PluginSettings::class)->missing($record, $this->assignment($record)) === [];
    }

    /**
     * The fields set on this page. The shared ones are on the plugin's page.
     *
     * @return list<SettingField>
     */
    private function botFields(Plugin $record): array
    {
        return app(PluginSettings::class)->fieldsFor($record->slug, SettingField::SCOPE_BOT);
    }

    /**
     * Runs one change and reports the outcome. A refusal from the rules is shown, not thrown.
     */
    private function perform(Closure $operation, string $success): void
    {
        try {
            $operation();
        } catch (PackageException $e) {
            Notification::make()->danger()->title($e->getMessage())->send();

            return;
        }

        Notification::make()->success()->title($success)->send();
    }
}
