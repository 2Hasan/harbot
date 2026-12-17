<?php

declare(strict_types=1);

namespace App\Filament\Resources\Broadcasts\Schemas;

use App\Broadcasts\TelegramHtml;
use App\Enums\BroadcastStatus;
use App\Models\Broadcast;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\HtmlString;

/**
 * The progress page (§7). It refreshes every three seconds while the broadcast runs.
 */
class BroadcastInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('broadcasts.sections.progress'))
                    ->columns(4)
                    ->poll('3s')
                    ->schema([
                        TextEntry::make('status')
                            ->label(__('broadcasts.fields.status'))
                            ->badge()
                            ->extraAttributes(['class' => 'hb-status'])
                            ->formatStateUsing(fn (BroadcastStatus $state): string => $state->label())
                            ->color(fn (BroadcastStatus $state): string => $state->color()),

                        TextEntry::make('total')
                            ->label(__('broadcasts.fields.total')),

                        TextEntry::make('sent')
                            ->label(__('broadcasts.fields.sent')),

                        TextEntry::make('failed')
                            ->label(__('broadcasts.fields.failed')),

                        TextEntry::make('blocked')
                            ->label(__('broadcasts.fields.blocked')),

                        TextEntry::make('scheduled_at')
                            ->label(__('broadcasts.fields.send_at'))
                            ->dateTime()
                            ->timezone(fn (Broadcast $record): string => $record->sendingBot()->time_zone)
                            ->placeholder('—'),

                        TextEntry::make('started_at')
                            ->label(__('broadcasts.fields.started_at'))
                            ->dateTime()
                            ->placeholder('—'),

                        TextEntry::make('finished_at')
                            ->label(__('broadcasts.fields.finished_at'))
                            ->dateTime()
                            ->placeholder('—'),

                        TextEntry::make('waiting')
                            ->label(__('broadcasts.fields.waiting'))
                            ->state(fn (Broadcast $record): string => self::waitingText($record))
                            ->columnSpanFull(),
                    ]),

                Section::make(__('broadcasts.sections.message'))
                    ->schema([
                        TextEntry::make('bot.name')
                            ->label(__('broadcasts.fields.bot')),

                        TextEntry::make('preview')
                            ->label(__('broadcasts.fields.preview'))
                            ->html()
                            ->state(fn (Broadcast $record): HtmlString => new HtmlString(
                                TelegramHtml::render($record->contentValue()->text),
                            ))
                            ->columnSpanFull(),
                    ]),
            ]);
    }

    /**
     * Says why a scheduled broadcast has not started yet. Empty when there is nothing to wait for.
     */
    private static function waitingText(Broadcast $record): string
    {
        if ($record->status !== BroadcastStatus::Scheduled) {
            return '';
        }

        if ($record->sendingBot()->trashed()) {
            return __('broadcasts.fields.waiting_deleted');
        }

        if ($record->sendingBot()->in_maintenance) {
            return __('broadcasts.fields.waiting_maintenance');
        }

        if (! $record->sendingBot()->isActive()) {
            return __('broadcasts.fields.waiting_inactive');
        }

        return '';
    }
}
