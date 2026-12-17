<?php

declare(strict_types=1);

namespace App\Filament\Resources\Bots\Pages;

use App\Bots\BotException;
use App\Bots\BotManager;
use App\Enums\BotStatus;
use App\Filament\Charts\BotActiveUsersChart;
use App\Filament\Charts\BotCommandsChart;
use App\Filament\Charts\BotMessagesChart;
use App\Filament\Resources\Bots\BotResource;
use App\Models\Bot;
use App\Operations\BotOperations;
use App\Telegram\TelegramApiException;
use App\Telegram\Username;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

class ViewBot extends ViewRecord
{
    protected static string $resource = BotResource::class;

    public function getTitle(): string|Htmlable
    {
        return $this->bot()->name;
    }

    /**
     * The bot's mark and name, so it is clear at once which bot this is (§12, the bot mark).
     */
    public function getHeading(): string|Htmlable|null
    {
        return view('filament.bots.heading', ['bot' => $this->bot()]);
    }

    public function getSubheading(): string|Htmlable|null
    {
        return Username::display($this->bot()->username);
    }

    /**
     * The bot's statistics (§8): messages, active users, and command executions, for a period the operator chooses.
     *
     * @return array<mixed>
     */
    protected function getFooterWidgets(): array
    {
        /** @var Bot $bot */
        $bot = $this->getRecord();

        return [
            BotMessagesChart::make(['record' => $bot]),
            BotActiveUsersChart::make(['record' => $bot]),
            BotCommandsChart::make(['record' => $bot]),
        ];
    }

    /**
     * Every lifecycle action of §3, shown only when it applies to the bot's current state. The two used most stand alone,
     * and the rest are in one menu.
     */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('simulator')
                ->label(__('simulator.open'))
                ->color('gray')
                ->url(fn (Bot $record): string => BotResource::getUrl('simulator', ['record' => $record])),

            Action::make('activate')
                ->label(__('bots.actions.activate'))
                ->color('primary')
                ->visible(fn (Bot $record): bool => ! $record->trashed() && $record->status === BotStatus::Paused)
                ->action(function (Bot $record): void {
                    $this->perform(fn () => app(BotManager::class)->activate($record), 'bots.notifications.activated');
                }),

            Action::make('pause')
                ->label(__('bots.actions.pause'))
                ->modalSubmitActionLabel(__('bots.actions.pause'))
                ->color('gray')
                ->visible(fn (Bot $record): bool => ! $record->trashed() && $record->status === BotStatus::Active)
                ->schema([
                    Toggle::make('drop_pending_updates')
                        ->label(__('bots.actions.drop_pending'))
                        ->default(false),
                ])
                ->action(function (Bot $record, array $data): void {
                    $drop = (bool) ($data['drop_pending_updates'] ?? false);

                    $this->perform(fn () => app(BotManager::class)->pause($record, $drop), 'bots.notifications.paused');
                }),

            ActionGroup::make([
                Action::make('maintenance_start')
                    ->label(__('operations.panel.maintenance_start'))
                    ->modalSubmitActionLabel(__('operations.panel.maintenance_start'))
                    ->color('warning')
                    ->visible(fn (Bot $record): bool => ! $record->trashed() && ! $record->in_maintenance)
                    ->schema([
                        Textarea::make('message')
                            ->label(__('operations.panel.maintenance_message'))
                            ->helperText(__('operations.panel.maintenance_help'))
                            ->rows(3)
                            ->maxLength(1000),
                    ])
                    ->action(function (Bot $record, array $data): void {
                        app(BotOperations::class)->startMaintenance($record, is_string($data['message'] ?? null) ? $data['message'] : null);

                        $record->refresh();

                        Notification::make()->success()->title(__('operations.panel.maintenance_saved'))->send();
                    }),

                Action::make('maintenance_stop')
                    ->label(__('operations.panel.maintenance_stop'))
                    ->color('gray')
                    ->visible(fn (Bot $record): bool => ! $record->trashed() && $record->in_maintenance)
                    ->action(function (Bot $record): void {
                        app(BotOperations::class)->endMaintenance($record);

                        $record->refresh();

                        Notification::make()->success()->title(__('operations.panel.maintenance_saved'))->send();
                    }),

                Action::make('limits')
                    ->label(__('operations.panel.limits'))
                    ->color('gray')
                    ->visible(fn (Bot $record): bool => ! $record->trashed())
                    ->schema([
                        TextInput::make('limit')
                            ->label(__('operations.panel.limit'))
                            ->numeric()
                            ->integer()
                            ->required()
                            ->minValue(BotOperations::MIN_LIMIT)
                            ->maxValue(BotOperations::MAX_LIMIT),
                        TextInput::make('cooldown')
                            ->label(__('operations.panel.cooldown'))
                            ->numeric()
                            ->integer()
                            ->required()
                            ->minValue(BotOperations::MIN_COOLDOWN)
                            ->maxValue(BotOperations::MAX_COOLDOWN),
                    ])
                    ->fillForm(fn (Bot $record): array => [
                        'limit' => $record->flood_limit,
                        'cooldown' => $record->flood_cooldown,
                    ])
                    ->action(function (Bot $record, array $data): void {
                        try {
                            app(BotOperations::class)->setLimits($record, (int) $data['limit'], (int) $data['cooldown']);
                        } catch (InvalidArgumentException) {
                            Notification::make()->danger()->title(__('operations.panel.out_of_range'))->send();

                            return;
                        }

                        $record->refresh();

                        Notification::make()->success()->title(__('operations.panel.limits_saved'))->send();
                    }),

                Action::make('refresh_info')
                    ->label(__('bots.actions.refresh_info'))
                    ->color('gray')
                    ->visible(fn (Bot $record): bool => ! $record->trashed())
                    ->action(function (Bot $record): void {
                        $this->perform(fn () => app(BotManager::class)->refreshInfo($record), 'bots.notifications.info_refreshed');
                    }),

                Action::make('check_webhook')
                    ->label(__('bots.actions.check_webhook'))
                    ->color('gray')
                    ->visible(fn (Bot $record): bool => ! $record->trashed())
                    ->action(function (Bot $record): void {
                        $this->perform(fn () => app(BotManager::class)->checkWebhook($record), 'bots.notifications.webhook_checked');
                    }),

                Action::make('replace_token')
                    ->label(__('bots.actions.replace_token'))
                    ->modalSubmitActionLabel(__('bots.actions.replace_token'))
                    ->color('gray')
                    ->visible(fn (Bot $record): bool => ! $record->trashed())
                    ->schema([
                        TextInput::make('token')
                            ->label(__('bots.fields.token'))
                            ->password()
                            ->revealable()
                            ->required()
                            ->autocomplete('off')
                            ->regex('/^\d+:[\w-]+$/')
                            ->validationMessages(['regex' => __('bots.errors.token_format')]),
                    ])
                    ->action(function (Bot $record, array $data): void {
                        $this->perform(fn () => app(BotManager::class)->replaceToken($record, (string) $data['token']), 'bots.notifications.token_replaced');
                    }),

                EditAction::make()
                    ->label(__('bots.actions.edit'))
                    ->color('gray')
                    ->visible(fn (Bot $record): bool => ! $record->trashed()),

                Action::make('delete')
                    ->label(__('bots.actions.delete'))
                    ->modalSubmitActionLabel(__('bots.actions.delete'))
                    ->color('danger')
                    ->visible(fn (Bot $record): bool => ! $record->trashed())
                    ->requiresConfirmation()
                    ->modalDescription(__('bots.confirm.delete'))
                    ->action(function (Bot $record): mixed {
                        $removed = app(BotManager::class)->delete($record);

                        Notification::make()
                            ->success()
                            ->title(__('bots.notifications.deleted'))
                            ->body($removed ? null : $this->text('bots.notifications.deleted_webhook_kept'))
                            ->send();

                        return redirect(BotResource::getUrl('index'));
                    }),
            ])
                ->label(__('bots.actions.more'))
                ->icon(Heroicon::OutlinedEllipsisHorizontal)
                ->color('gray')
                ->button(),

            Action::make('restore')
                ->label(__('bots.actions.restore'))
                ->color('primary')
                ->visible(fn (Bot $record): bool => $record->trashed())
                ->action(function (Bot $record): void {
                    $this->perform(fn () => app(BotManager::class)->restore($record), 'bots.notifications.restored');
                }),

            Action::make('delete_permanently')
                ->label(__('bots.actions.delete_permanently'))
                ->modalSubmitActionLabel(__('bots.actions.delete_permanently'))
                ->color('danger')
                ->visible(fn (Bot $record): bool => $record->trashed())
                ->requiresConfirmation()
                ->modalDescription(__('bots.confirm.delete_permanently'))
                ->schema([
                    TextInput::make('username')
                        ->label(__('bots.actions.confirm_username'))
                        ->prefix('@')
                        ->required()
                        ->autocomplete('off'),
                ])
                ->action(function (Bot $record, array $data): mixed {
                    try {
                        app(BotManager::class)->forceDelete($record, (string) $data['username']);
                    } catch (BotException $e) {
                        Notification::make()->danger()->title($e->getMessage())->send();

                        return null;
                    }

                    Notification::make()->success()->title(__('bots.notifications.permanently_deleted'))->send();

                    return redirect(BotResource::getUrl('index'));
                }),
        ];
    }

    private function bot(): Bot
    {
        $record = $this->getRecord();

        assert($record instanceof Bot);

        return $record;
    }

    /**
     * Runs one lifecycle step and reports the outcome. A rule or a Telegram failure is shown as a
     * message, not as an error page.
     */
    private function perform(Closure $operation, string $successKey): void
    {
        try {
            $operation();
        } catch (BotException|TelegramApiException $e) {
            Notification::make()->danger()->title($e->getMessage())->send();

            return;
        }

        if ($this->record instanceof Model) {
            $this->record->refresh();
        }

        Notification::make()->success()->title($this->text($successKey))->send();
    }

    /**
     * A translated line as a plain string. Translation lookups are typed as mixed, so the value is checked here.
     */
    private function text(string $key): string
    {
        $line = __($key);

        return is_string($line) ? $line : $key;
    }
}
