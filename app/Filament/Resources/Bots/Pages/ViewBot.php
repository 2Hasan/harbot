<?php

namespace App\Filament\Resources\Bots\Pages;

use App\Bots\BotException;
use App\Bots\BotManager;
use App\Enums\BotStatus;
use App\Filament\Resources\Bots\BotResource;
use App\Models\Bot;
use App\Telegram\TelegramApiException;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Database\Eloquent\Model;

class ViewBot extends ViewRecord
{
    protected static string $resource = BotResource::class;

    /**
     * Every lifecycle action of §3, shown only when it applies to the bot's current state.
     */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('activate')
                ->label(__('bots.actions.activate'))
                ->color('primary')
                ->visible(fn (Bot $record): bool => ! $record->trashed() && $record->status === BotStatus::Paused)
                ->action(function (Bot $record): void {
                    $this->perform(fn () => app(BotManager::class)->activate($record), 'bots.notifications.activated');
                }),

            Action::make('pause')
                ->label(__('bots.actions.pause'))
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

            Action::make('delete')
                ->label(__('bots.actions.delete'))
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

            Action::make('restore')
                ->label(__('bots.actions.restore'))
                ->color('primary')
                ->visible(fn (Bot $record): bool => $record->trashed())
                ->action(function (Bot $record): void {
                    $this->perform(fn () => app(BotManager::class)->restore($record), 'bots.notifications.restored');
                }),

            Action::make('delete_permanently')
                ->label(__('bots.actions.delete_permanently'))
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

            EditAction::make()
                ->visible(fn (Bot $record): bool => ! $record->trashed()),
        ];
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
