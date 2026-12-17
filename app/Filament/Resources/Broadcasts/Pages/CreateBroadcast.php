<?php

declare(strict_types=1);

namespace App\Filament\Resources\Broadcasts\Pages;

use App\Broadcasts\Audience;
use App\Broadcasts\AudienceFilters;
use App\Broadcasts\BroadcastContent;
use App\Broadcasts\BroadcastException;
use App\Broadcasts\BroadcastService;
use App\Filament\Resources\Broadcasts\BroadcastResource;
use App\Filament\Resources\Broadcasts\Schemas\BroadcastForm;
use App\Models\Bot;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Filament\Schemas\Schema;
use Filament\Support\Exceptions\Halt;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;
use Throwable;

/**
 * The composer (§7). The header actions save a draft, schedule it, or send it now. A test goes only to the operator's chat.
 */
class CreateBroadcast extends CreateRecord
{
    protected static string $resource = BroadcastResource::class;

    /** Which action asked for the record: "draft", "schedule", or "send". It is set just before the create. */
    public string $mode = 'draft';

    public function getTitle(): string|Htmlable
    {
        return __('broadcasts.panel.new');
    }

    public function form(Schema $schema): Schema
    {
        return BroadcastForm::configure($schema);
    }

    /**
     * The footer buttons are replaced by the header actions below, so each one says what it does.
     *
     * @return array<int, Action>
     */
    protected function getFormActions(): array
    {
        return [];
    }

    /**
     * @return array<int, Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('test')
                ->label(__('broadcasts.panel.test'))
                ->color('gray')
                ->action(fn () => $this->sendTest()),

            Action::make('draft')
                ->label(__('broadcasts.panel.save_draft'))
                ->color('gray')
                ->action(function (): void {
                    $this->mode = 'draft';
                    $this->create();
                }),

            Action::make('schedule')
                ->label(__('broadcasts.panel.schedule'))
                ->color('gray')
                ->action(function (): void {
                    $this->mode = 'schedule';
                    $this->create();
                }),

            Action::make('send')
                ->label(__('broadcasts.panel.send_now'))
                ->modalSubmitActionLabel(__('broadcasts.panel.send_now'))
                ->color('primary')
                ->requiresConfirmation()
                ->modalDescription(fn (): string => $this->confirmation())
                ->action(function (): void {
                    $this->mode = 'send';
                    $this->create();
                }),
        ];
    }

    /**
     * Creates the draft, then does what the action asked. A refusal stops the create, so nothing half-made is kept.
     *
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        $bot = $this->bot($data);

        if ($bot === null) {
            $this->refuse(__('broadcasts.errors.bot_required'));
        }

        $service = app(BroadcastService::class);

        try {
            $broadcast = $service->create($bot, BroadcastContent::fromArray($data), AudienceFilters::fromArray($data));

            if ($this->mode === 'schedule') {
                $service->schedule($broadcast, $this->scheduledAt($bot, $data));
            }

            if ($this->mode === 'send') {
                $service->start($broadcast);
            }

            return $broadcast;
        } catch (BroadcastException $e) {
            $this->refuse($e->getMessage());
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function bot(array $data): ?Bot
    {
        $id = $data['bot_id'] ?? null;

        return is_numeric($id) ? Bot::query()->find((int) $id) : null;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function scheduledAt(Bot $bot, array $data): CarbonImmutable
    {
        $value = $data['send_at'] ?? null;

        if (! is_string($value) || $value === '') {
            $this->refuse(__('broadcasts.errors.time_required'));
        }

        try {
            // The time is typed in the bot's time zone, not the panel's.
            return CarbonImmutable::parse($value, $bot->time_zone);
        } catch (Throwable) {
            $this->refuse(__('broadcasts.errors.time_invalid'));
        }
    }

    private function sendTest(): void
    {
        $data = $this->form->getState();
        $bot = $this->bot($data);

        if ($bot === null) {
            Notification::make()->danger()->title(__('broadcasts.errors.bot_required'))->send();

            return;
        }

        try {
            app(BroadcastService::class)->sendTest($bot, BroadcastContent::fromArray($data));

            Notification::make()->success()->title(__('broadcasts.panel.test_sent'))->send();
        } catch (BroadcastException $e) {
            Notification::make()->danger()->title($e->getMessage())->send();
        }
    }

    private function confirmation(): string
    {
        $data = $this->formState();
        $bot = $this->bot($data);

        if ($bot === null) {
            return __('broadcasts.errors.bot_required');
        }

        $count = app(Audience::class)->count($bot, AudienceFilters::fromArray($data));

        return __('broadcasts.panel.confirm_send', ['count' => $count]);
    }

    /**
     * The form's current values as an array, for the helpers that read them.
     *
     * @return array<string, mixed>
     */
    private function formState(): array
    {
        $state = $this->form->getRawState();

        return $state instanceof Arrayable ? $state->toArray() : $state;
    }

    /**
     * Shows why the action stopped, and halts it. Halting rolls back the draft that was being created.
     */
    private function refuse(string $message): never
    {
        Notification::make()->danger()->title($message)->send();

        throw new Halt;
    }
}
