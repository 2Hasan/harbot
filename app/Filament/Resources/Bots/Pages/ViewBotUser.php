<?php

declare(strict_types=1);

namespace App\Filament\Resources\Bots\Pages;

use App\Conversations\PanelReply;
use App\Conversations\UserHistory;
use App\Conversations\UserModeration;
use App\Enums\UserStatus;
use App\Filament\Resources\Bots\BotResource;
use App\Models\Bot;
use App\Models\BotUser;
use App\Models\Message;
use App\Models\Tag;
use Filament\Actions\Action;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Page;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Locked;
use Livewire\WithPagination;
use Throwable;

/**
 * One user of one bot (§5, §12): who they are, the conversation, and the operator's actions on them.
 *
 * Only the ids are kept between requests, and locked, so a soft-deleted bot still loads (Livewire would not rehydrate it).
 */
class ViewBotUser extends Page
{
    use WithPagination;

    protected static string $resource = BotResource::class;

    protected string $view = 'filament.resources.bots.pages.view-bot-user';

    #[Locked]
    public int $botId;

    #[Locked]
    public int $botUserId;

    /** The search box above the conversation. */
    public string $search = '';

    public function mount(int|string $record, int|string $user): void
    {
        $bot = $this->resolveRecord($record);

        assert($bot instanceof Bot);

        $this->botId = $bot->id;
        $this->botUserId = BotUser::query()
            ->where('bot_id', $this->botId)
            ->whereKey($user)
            ->firstOrFail()
            ->id;
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function bot(): Bot
    {
        return Bot::withTrashed()->findOrFail($this->botId);
    }

    public function botUser(): BotUser
    {
        return BotUser::query()
            ->where('bot_id', $this->botId)
            ->whereKey($this->botUserId)
            ->with('telegramUser')
            ->firstOrFail();
    }

    public function getTitle(): string
    {
        return $this->botUser()->telegramUser?->displayName() ?? '';
    }

    /**
     * @return array<string, string>
     */
    public function getBreadcrumbs(): array
    {
        $bot = $this->bot();

        return [
            BotResource::getUrl('index') => BotResource::getPluralModelLabel(),
            BotResource::getUrl('view', ['record' => $bot]) => $bot->name,
            '' => $this->getTitle(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        return [
            'bot' => $this->bot(),
            'botUser' => $this->botUser(),
        ];
    }

    /**
     * The conversation, one page at a time. Read by the view.
     *
     * @return LengthAwarePaginator<int, Message>
     */
    public function history(): LengthAwarePaginator
    {
        return UserHistory::of($this->botUser(), trim($this->search));
    }

    /**
     * @return array<int, Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('reply')
                ->label(__('users.panel.reply'))
                ->modalSubmitActionLabel(__('users.panel.send_reply'))
                ->color('primary')
                ->schema([
                    Textarea::make('text')
                        ->label(__('users.panel.reply_text'))
                        ->required()
                        ->maxLength(4096)
                        ->rows(4),
                ])
                ->action(function (array $data): void {
                    $this->reply((string) $data['text']);
                }),

            Action::make('tags')
                ->label(__('users.panel.edit_tags'))
                ->color('gray')
                ->schema([
                    Select::make('tags')
                        ->label(__('users.panel.tags'))
                        ->multiple()
                        ->searchable()
                        ->options(fn (): array => Tag::query()
                            ->where('bot_id', $this->botId)
                            ->orderBy('name')
                            ->pluck('name', 'id')
                            ->all())
                        ->createOptionForm([
                            TextInput::make('name')
                                ->label(__('users.panel.tag_name'))
                                ->required()
                                ->maxLength(64),
                            ColorPicker::make('color')
                                ->label(__('users.panel.tag_color'))
                                ->default('#6B7280'),
                        ])
                        ->createOptionUsing(fn (array $data): int => Tag::query()->firstOrCreate(
                            ['bot_id' => $this->botId, 'name' => (string) $data['name']],
                            ['color' => (string) ($data['color'] ?? '#6B7280')],
                        )->id),
                ])
                ->fillForm(fn (): array => [
                    'tags' => app(UserModeration::class)->tagsOf($this->botUser())->pluck('id')->all(),
                ])
                ->action(function (array $data): void {
                    $ids = is_array($data['tags'] ?? null)
                        ? array_values(array_map(static fn (mixed $id): int => is_numeric($id) ? (int) $id : 0, $data['tags']))
                        : [];

                    app(UserModeration::class)->setTags($this->botUser(), $ids);

                    Notification::make()->success()->title(__('users.notifications.tags_saved'))->send();
                }),

            Action::make('ban')
                ->label(__('users.panel.ban'))
                ->color('danger')
                ->visible(fn (): bool => $this->botUser()->status !== UserStatus::Banned)
                ->requiresConfirmation()
                ->modalDescription(__('users.panel.ban_confirm'))
                ->action(function (): void {
                    app(UserModeration::class)->ban($this->botUser());

                    Notification::make()->success()->title(__('users.notifications.banned'))->send();
                }),

            Action::make('unban')
                ->label(__('users.panel.unban'))
                ->color('primary')
                ->visible(fn (): bool => $this->botUser()->status === UserStatus::Banned)
                ->action(function (): void {
                    app(UserModeration::class)->unban($this->botUser());

                    Notification::make()->success()->title(__('users.notifications.unbanned'))->send();
                }),
        ];
    }

    /**
     * Sends the reply. A refusal because the user blocked the bot is named as such. Any other failure gets a generic notice,
     * since Telegram's own text can contain the token.
     */
    private function reply(string $text): void
    {
        $botUser = $this->botUser();
        $telegramUser = $botUser->telegramUser;

        if ($telegramUser === null) {
            return;
        }

        try {
            app(PanelReply::class)->send($this->bot(), $telegramUser, $text);
        } catch (Throwable) {
            // The capture may have marked the user as blocked during the send.
            Notification::make()
                ->danger()
                ->title($this->botUser()->status === UserStatus::BlockedBot
                    ? __('users.notifications.blocked_send')
                    : __('users.notifications.failed_send'))
                ->send();

            return;
        }

        Notification::make()->success()->title(__('users.notifications.sent'))->send();
    }
}
