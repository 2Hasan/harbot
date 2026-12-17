<?php

declare(strict_types=1);

namespace App\Filament\Resources\UpdateLogs\Schemas;

use App\Enums\UpdateResult;
use App\Models\UpdateLog;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontFamily;

/**
 * The detail of one update (§8): the full error and the stack trace, for an update that failed.
 */
class UpdateLogInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make()
                    ->columns(2)
                    ->schema([
                        TextEntry::make('created_at')
                            ->label(__('insight.update_log.at'))
                            ->dateTime(),

                        TextEntry::make('bot.name')
                            ->label(__('insight.update_log.bot')),

                        TextEntry::make('telegram_chat_id')
                            ->label(__('insight.update_log.chat'))
                            ->fontFamily(FontFamily::Mono)
                            ->placeholder('—'),

                        TextEntry::make('telegram_user_id')
                            ->label(__('insight.update_log.user'))
                            ->fontFamily(FontFamily::Mono)
                            ->placeholder('—'),

                        TextEntry::make('plugin_slug')
                            ->label(__('insight.update_log.plugin'))
                            ->placeholder(__('insight.update_log.system')),

                        TextEntry::make('command')
                            ->label(__('insight.update_log.command'))
                            ->fontFamily(FontFamily::Mono)
                            ->placeholder('—'),

                        TextEntry::make('result')
                            ->label(__('insight.update_log.result'))
                            ->badge()
                            ->extraAttributes(['class' => 'hb-status'])
                            ->formatStateUsing(fn (UpdateResult $state): string => $state->label()),

                        TextEntry::make('note')
                            ->label(__('insight.update_log.note'))
                            ->formatStateUsing(fn (?string $state): string => $state === null
                                ? '—'
                                : __('insight.notes.'.$state))
                            ->placeholder('—'),

                        TextEntry::make('duration_ms')
                            ->label(__('insight.update_log.duration'))
                            ->formatStateUsing(fn (int $state): string => __('insight.update_log.milliseconds', ['value' => $state])),
                    ]),

                Section::make(__('insight.update_log.error'))
                    ->columns(1)
                    ->visible(fn (UpdateLog $record): bool => $record->error_message !== null)
                    ->schema([
                        TextEntry::make('error_class')
                            ->label(__('insight.update_log.error_class'))
                            ->fontFamily(FontFamily::Mono),

                        TextEntry::make('error_message')
                            ->label(__('insight.update_log.error'))
                            ->columnSpanFull(),

                        TextEntry::make('trace')
                            ->label(__('insight.update_log.trace'))
                            ->fontFamily(FontFamily::Mono)
                            ->extraAttributes(['class' => 'whitespace-pre-wrap'])
                            ->columnSpanFull(),
                    ]),
            ]);
    }
}
