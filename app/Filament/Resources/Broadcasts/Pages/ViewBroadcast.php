<?php

declare(strict_types=1);

namespace App\Filament\Resources\Broadcasts\Pages;

use App\Broadcasts\Audience;
use App\Broadcasts\BroadcastException;
use App\Broadcasts\BroadcastService;
use App\Enums\BroadcastStatus;
use App\Filament\Resources\Broadcasts\BroadcastResource;
use App\Models\Broadcast;
use Closure;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Contracts\Support\Htmlable;

/**
 * One broadcast with its live progress, and the controls that apply to its state: start, pause, resume, cancel (§7).
 */
class ViewBroadcast extends ViewRecord
{
    protected static string $resource = BroadcastResource::class;

    public function getTitle(): string|Htmlable
    {
        $id = $this->getRecord()->getKey();

        return __('broadcasts.panel.number', ['id' => is_scalar($id) ? (string) $id : '']);
    }

    /**
     * @return array<int, Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('send')
                ->label(__('broadcasts.panel.send_now'))
                ->modalSubmitActionLabel(__('broadcasts.panel.send_now'))
                ->color('primary')
                ->visible(fn (Broadcast $record): bool => $this->waiting($record))
                ->requiresConfirmation()
                ->modalDescription(fn (Broadcast $record): string => __('broadcasts.panel.confirm_send', [
                    'count' => app(Audience::class)->count($record->sendingBot(), $record->audienceFilters()),
                ]))
                ->action(fn (Broadcast $record) => $this->perform(
                    fn () => app(BroadcastService::class)->start($record),
                    'broadcasts.panel.started',
                )),

            Action::make('pause')
                ->label(__('broadcasts.panel.pause'))
                ->color('gray')
                ->visible(fn (Broadcast $record): bool => $record->status === BroadcastStatus::Sending)
                ->action(fn (Broadcast $record) => $this->perform(
                    fn () => app(BroadcastService::class)->pause($record),
                    'broadcasts.panel.paused',
                )),

            Action::make('resume')
                ->label(__('broadcasts.panel.resume'))
                ->color('primary')
                ->visible(fn (Broadcast $record): bool => $record->status === BroadcastStatus::Paused)
                ->action(fn (Broadcast $record) => $this->perform(
                    fn () => app(BroadcastService::class)->resume($record),
                    'broadcasts.panel.resumed',
                )),

            Action::make('cancel')
                ->label(__('broadcasts.panel.cancel'))
                ->modalSubmitActionLabel(__('broadcasts.panel.cancel'))
                ->modalCancelActionLabel(__('broadcasts.panel.keep'))
                ->color('danger')
                ->visible(fn (Broadcast $record): bool => $this->cancellable($record))
                ->requiresConfirmation()
                ->modalDescription(__('broadcasts.panel.confirm_cancel'))
                ->action(fn (Broadcast $record) => $this->perform(
                    fn () => app(BroadcastService::class)->cancel($record),
                    'broadcasts.panel.cancelled',
                )),
        ];
    }

    /**
     * Runs one change, shows the result, and refreshes the page. A refusal from the service is shown as it is.
     *
     * @param  Closure(): void  $change
     */
    private function perform(Closure $change, string $successKey): void
    {
        try {
            $change();

            Notification::make()->success()->title(__($successKey))->send();
        } catch (BroadcastException $e) {
            Notification::make()->danger()->title($e->getMessage())->send();
        }

        $this->getRecord()->refresh();
    }

    private function waiting(Broadcast $record): bool
    {
        return in_array($record->status, [BroadcastStatus::Draft, BroadcastStatus::Scheduled], true);
    }

    private function cancellable(Broadcast $record): bool
    {
        return in_array($record->status, [
            BroadcastStatus::Draft,
            BroadcastStatus::Scheduled,
            BroadcastStatus::Sending,
            BroadcastStatus::Paused,
        ], true);
    }
}
