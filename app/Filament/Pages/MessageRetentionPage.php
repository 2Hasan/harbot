<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Conversations\MessageRetention;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;

/**
 * Sets how long messages are kept (§5). The change applies from the next daily prune.
 */
class MessageRetentionPage extends Page
{
    protected static ?string $slug = 'message-retention';

    protected static ?int $navigationSort = 90;

    public static function getNavigationLabel(): string|Htmlable
    {
        return __('users.retention.navigation');
    }

    public function getTitle(): string|Htmlable
    {
        return __('users.retention.title');
    }

    public function getSubheading(): string|Htmlable|null
    {
        return __('users.retention.current', ['days' => app(MessageRetention::class)->days()]);
    }

    /**
     * @return array<int, Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('edit')
                ->label(__('users.retention.edit'))
                ->color('primary')
                ->fillForm(fn (): array => ['days' => app(MessageRetention::class)->days()])
                ->schema([
                    TextInput::make('days')
                        ->label(__('users.retention.days'))
                        ->helperText(__('users.retention.help'))
                        ->numeric()
                        ->integer()
                        ->required()
                        ->minValue(MessageRetention::MIN_DAYS)
                        ->maxValue(MessageRetention::MAX_DAYS),
                ])
                ->action(function (array $data): void {
                    app(MessageRetention::class)->setDays((int) $data['days']);

                    Notification::make()->success()->title(__('users.retention.saved'))->send();
                }),
        ];
    }
}
