<?php

declare(strict_types=1);

namespace App\Filament\Resources\Bots\Pages;

use App\Bots\BotException;
use App\Bots\BotManager;
use App\Filament\Resources\Bots\BotResource;
use App\Models\Bot;
use App\Telegram\TelegramApiException;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\On;

class CreateBot extends CreateRecord
{
    protected static string $resource = BotResource::class;

    /**
     * Adding a bot is "ربط بوت" in the interface, never "إضافة بوت" (§12).
     */
    public function getTitle(): string|Htmlable
    {
        return __('bots.add');
    }

    protected function getCreateFormAction(): Action
    {
        return parent::getCreateFormAction()->label(__('bots.add'));
    }

    protected function getCreateAnotherFormAction(): Action
    {
        return parent::getCreateAnotherFormAction()->label(__('bots.add_another'));
    }

    /**
     * Adds the bot through the bot manager, which asks Telegram who the bot is (§3).
     */
    protected function handleRecordCreation(array $data): Model
    {
        try {
            $token = $data['token'] ?? '';

            return app(BotManager::class)->add(is_string($token) ? $token : '');
        } catch (BotException $e) {
            if ($e->trashedBot !== null) {
                $this->offerRestore($e->trashedBot);
            }

            throw ValidationException::withMessages(['data.token' => $e->getMessage()]);
        } catch (TelegramApiException $e) {
            throw ValidationException::withMessages(['data.token' => $e->getMessage()]);
        }
    }

    /**
     * A bot that was deleted earlier comes back with its data, which is what the owner usually wants (§3).
     */
    private function offerRestore(Bot $bot): void
    {
        Notification::make()
            ->warning()
            ->title(__('bots.errors.in_trash'))
            ->actions([
                Action::make('restore')
                    ->label(__('bots.actions.restore'))
                    ->button()
                    // A notification is sent to the browser as data, so a closure here would be dropped. It raises an event.
                    ->dispatch('restore-bot', ['bot' => $bot->id])
                    ->close(),
            ])
            ->persistent()
            ->send();
    }

    #[On('restore-bot')]
    public function restoreBot(int $bot): void
    {
        $trashed = Bot::onlyTrashed()->find($bot);

        if ($trashed === null) {
            return;
        }

        app(BotManager::class)->restore($trashed);

        Notification::make()->success()->title(__('bots.notifications.restored'))->send();

        $this->redirect(BotResource::getUrl('view', ['record' => $trashed]));
    }
}
