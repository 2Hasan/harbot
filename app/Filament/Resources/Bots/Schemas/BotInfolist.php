<?php

declare(strict_types=1);

namespace App\Filament\Resources\Bots\Schemas;

use App\Enums\BotStatus;
use App\Models\Bot;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

/**
 * The bot's facts in the main column, and the health of its webhook beside them (§12, Layout). The name and the mark are in
 * the page heading.
 */
class BotInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(['default' => 1, 'lg' => 3])
            ->components([
                Section::make(__('bots.details'))
                    ->columnSpan(['default' => 1, 'lg' => 2])
                    ->columns(['default' => 1, 'sm' => 2])
                    ->schema([
                        TextEntry::make('status')
                            ->label(__('bots.fields.status'))
                            ->badge()
                            ->extraAttributes(['class' => 'hb-status'])
                            ->formatStateUsing(fn (BotStatus $state): string => $state->label())
                            ->color(fn (BotStatus $state): string => $state === BotStatus::Active ? 'success' : 'gray'),
                        TextEntry::make('in_maintenance')
                            ->label(__('operations.panel.maintenance'))
                            ->badge()
                            ->extraAttributes(['class' => 'hb-status'])
                            ->formatStateUsing(fn (bool $state): string => $state ? __('operations.panel.state_on') : __('operations.panel.state_off'))
                            ->color(fn (bool $state): string => $state ? 'warning' : 'gray'),
                        TextEntry::make('telegram_id')
                            ->label(__('bots.fields.telegram_id'))
                            ->copyable(),
                        TextEntry::make('token')
                            ->label(__('bots.fields.token'))
                            ->state(fn (Bot $record): string => $record->maskedToken())
                            ->extraAttributes(['class' => 'hb-code'])
                            ->copyable(false),
                        TextEntry::make('time_zone')
                            ->label(__('bots.fields.time_zone')),
                        TextEntry::make('created_at')
                            ->label(__('bots.fields.created_at'))
                            ->dateTime(),
                    ]),

                Section::make(__('bots.webhook'))
                    ->columnSpan(1)
                    ->schema([
                        TextEntry::make('webhook_url')
                            ->label(__('bots.fields.webhook_url'))
                            ->state(fn (Bot $record): string => $record->webhookUrl())
                            ->extraAttributes(['class' => 'hb-code'])
                            ->copyable(),
                        TextEntry::make('webhook_pending_updates')
                            ->label(__('bots.fields.webhook_pending'))
                            ->numeric(),
                        TextEntry::make('webhook_last_error')
                            ->label(__('bots.fields.webhook_error'))
                            ->color('danger')
                            ->visible(fn (Bot $record): bool => $record->webhook_last_error !== null),
                        TextEntry::make('webhook_last_error_at')
                            ->label(__('bots.fields.webhook_error_at'))
                            ->dateTime()
                            ->visible(fn (Bot $record): bool => $record->webhook_last_error !== null),
                        TextEntry::make('webhook_checked_at')
                            ->label(__('bots.fields.webhook_checked_at'))
                            ->dateTime()
                            ->placeholder(__('bots.webhook_never_checked')),
                    ]),
            ]);
    }
}
