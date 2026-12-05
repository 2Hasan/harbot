<?php

declare(strict_types=1);

namespace App\Filament\Resources\Bots\Schemas;

use App\Enums\BotStatus;
use App\Models\Bot;
use Filament\Infolists\Components\ImageEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class BotInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make()
                    ->schema([
                        ImageEntry::make('photo')
                            ->label('')
                            ->state(fn (Bot $record): string => $record->photoUrl())
                            ->circular()
                            ->imageHeight('5rem'),
                        TextEntry::make('name')
                            ->label(__('bots.fields.name')),
                        TextEntry::make('username')
                            ->label(__('bots.fields.username'))
                            ->prefix('@')
                            ->placeholder('—'),
                        TextEntry::make('telegram_id')
                            ->label(__('bots.fields.telegram_id'))
                            ->copyable(),
                        TextEntry::make('token')
                            ->label(__('bots.fields.token'))
                            ->state(fn (Bot $record): string => $record->maskedToken())
                            ->copyable(false),
                        TextEntry::make('status')
                            ->label(__('bots.fields.status'))
                            ->badge()
                            ->formatStateUsing(fn (BotStatus $state): string => $state->label())
                            ->color(fn (BotStatus $state): string => $state === BotStatus::Active ? 'success' : 'gray'),
                        TextEntry::make('in_maintenance')
                            ->label(__('operations.panel.maintenance'))
                            ->formatStateUsing(fn (bool $state): string => $state ? __('operations.panel.maintenance_on') : __('operations.panel.maintenance_off'))
                            ->badge()
                            ->color(fn (bool $state): string => $state ? 'warning' : 'gray'),
                        TextEntry::make('time_zone')
                            ->label(__('bots.fields.time_zone')),
                        TextEntry::make('created_at')
                            ->label(__('bots.fields.created_at'))
                            ->dateTime(),
                    ])
                    ->columns(2),

                Section::make(__('bots.fields.webhook_url'))
                    ->schema([
                        TextEntry::make('webhook_url')
                            ->label(__('bots.fields.webhook_url'))
                            ->state(fn (Bot $record): string => $record->webhookUrl())
                            ->copyable(),
                        TextEntry::make('webhook_pending_updates')
                            ->label(__('bots.fields.webhook_pending'))
                            ->numeric(),
                        TextEntry::make('webhook_last_error')
                            ->label(__('bots.fields.webhook_error'))
                            ->placeholder('—')
                            ->color('danger'),
                        TextEntry::make('webhook_last_error_at')
                            ->label(__('bots.fields.webhook_error_at'))
                            ->dateTime()
                            ->placeholder('—'),
                        TextEntry::make('webhook_checked_at')
                            ->label(__('bots.fields.webhook_checked_at'))
                            ->dateTime()
                            ->placeholder('—'),
                    ])
                    ->columns(2),
            ]);
    }
}
