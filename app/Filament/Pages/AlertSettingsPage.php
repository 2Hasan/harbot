<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Enums\AlertType;
use App\Enums\BotStatus;
use App\Models\Bot;
use App\Operations\Alerts;
use App\Operations\OperatorSettings;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Component;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;

/**
 * Where alerts go, and which kinds are on (§6). The owner's Telegram id is set here, and a test alert checks the channel.
 */
class AlertSettingsPage extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBell;

    protected static ?int $navigationSort = 20;

    protected static ?string $slug = 'alert-settings';

    protected string $view = 'filament.pages.alert-settings';

    public static function getNavigationGroup(): ?string
    {
        return __('navigation.system');
    }

    public static function getNavigationLabel(): string|Htmlable
    {
        return __('operations.panel.alerts_nav');
    }

    public function getTitle(): string|Htmlable
    {
        return __('operations.panel.alerts_title');
    }

    public function getSubheading(): string|Htmlable|null
    {
        return __('operations.panel.alerts_help');
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $operator = app(OperatorSettings::class);

        return [
            'bot' => $operator->alertsBot(),
            'owner' => $operator->ownerTelegramId(),
            'types' => $operator->alertTypes(),
            'settingsUrl' => SettingsPage::getUrl(),
        ];
    }

    /**
     * @return array<int, Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('edit')
                ->label(__('operations.panel.edit'))
                ->color('primary')
                ->fillForm(fn (): array => $this->state())
                ->schema($this->schema())
                ->action(function (array $data): void {
                    $operator = app(OperatorSettings::class);

                    $operator->setAlertsBotId(is_numeric($data['alerts_bot_id'] ?? null) ? (int) $data['alerts_bot_id'] : null);

                    $types = [];

                    foreach (AlertType::cases() as $type) {
                        $types[$type->value] = ($data['type_'.$type->value] ?? false) === true;
                    }

                    $operator->setAlertTypes($types);

                    Notification::make()->success()->title(__('operations.panel.saved'))->send();
                }),

            Action::make('test')
                ->label(__('operations.panel.send_test'))
                ->color('gray')
                ->action(function (): void {
                    if (app(Alerts::class)->test()) {
                        Notification::make()->success()->title(__('operations.panel.test_sent'))->send();

                        return;
                    }

                    Notification::make()->danger()->title(__('operations.panel.test_failed'))->send();
                }),
        ];
    }

    /**
     * @return array<int, Component>
     */
    private function schema(): array
    {
        $components = [
            Select::make('alerts_bot_id')
                ->label(__('operations.panel.alerts_bot'))
                ->options(fn (): array => Bot::query()
                    ->where('status', BotStatus::Active)
                    ->orderBy('name')
                    ->pluck('name', 'id')
                    ->all())
                ->searchable()
                ->helperText(__('operations.panel.alerts_bot_help')),
        ];

        foreach (AlertType::cases() as $type) {
            $components[] = Toggle::make('type_'.$type->value)
                ->label($type->label());
        }

        return $components;
    }

    /**
     * @return array<string, mixed>
     */
    private function state(): array
    {
        $operator = app(OperatorSettings::class);
        $state = [
            'alerts_bot_id' => $operator->alertsBot()?->id,
        ];

        foreach ($operator->alertTypes() as $kind => $enabled) {
            $state['type_'.$kind] = $enabled;
        }

        return $state;
    }
}
