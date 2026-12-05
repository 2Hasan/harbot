<?php

namespace App\Filament\Pages;

use App\Enums\AlertType;
use App\Enums\BotStatus;
use App\Models\Bot;
use App\Operations\Alerts;
use App\Operations\OperatorSettings;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Component;
use Illuminate\Contracts\Support\Htmlable;

/**
 * Where alerts go, and which kinds are on (§6). The owner's Telegram id is set here, and a test alert checks the channel.
 */
class AlertSettingsPage extends Page
{
    protected static ?string $slug = 'alert-settings';

    protected static ?int $navigationSort = 92;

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
        $operator = app(OperatorSettings::class);
        $bot = $operator->alertsBot();
        $owner = $operator->ownerTelegramId();

        return __('operations.panel.summary', [
            'bot' => $bot !== null ? ($bot->username !== null ? '@'.$bot->username : $bot->name) : __('operations.panel.not_set'),
            'owner' => $owner !== null ? (string) $owner : __('operations.panel.not_set'),
        ]);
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
                    $operator->setOwnerTelegramId(is_numeric($data['owner_telegram_id'] ?? null) ? (int) $data['owner_telegram_id'] : null);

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

            TextInput::make('owner_telegram_id')
                ->label(__('operations.panel.owner'))
                ->numeric()
                ->integer()
                ->helperText(__('operations.panel.owner_help')),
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
            'owner_telegram_id' => $operator->ownerTelegramId(),
        ];

        foreach ($operator->alertTypes() as $kind => $enabled) {
            $state['type_'.$kind] = $enabled;
        }

        return $state;
    }
}
