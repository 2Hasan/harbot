<?php

declare(strict_types=1);

namespace App\Filament\Resources\Bots\Tables;

use App\Enums\BotStatus;
use App\Models\Bot;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;

class BotsTable
{
    public static function configure(Table $table): Table
    {
        $statuses = [];

        foreach (BotStatus::cases() as $status) {
            $statuses[$status->value] = $status->label();
        }

        return $table
            ->columns([
                ImageColumn::make('photo')
                    ->label('')
                    ->getStateUsing(fn (Bot $record): string => $record->photoUrl())
                    ->circular()
                    ->imageHeight(40),
                TextColumn::make('name')
                    ->label(__('bots.fields.name'))
                    ->description(fn (Bot $record): ?string => $record->username !== null ? '@'.$record->username : null)
                    ->searchable()
                    ->sortable(),
                TextColumn::make('status')
                    ->label(__('bots.fields.status'))
                    ->badge()
                    ->formatStateUsing(fn (BotStatus $state): string => $state->label())
                    ->color(fn (BotStatus $state): string => $state === BotStatus::Active ? 'success' : 'gray'),
                TextColumn::make('in_maintenance')
                    ->label(__('operations.panel.maintenance'))
                    ->formatStateUsing(fn (bool $state): string => $state ? __('operations.panel.maintenance_on') : __('operations.panel.maintenance_off'))
                    ->badge()
                    ->color(fn (bool $state): string => $state ? 'warning' : 'gray'),
                TextColumn::make('webhook_last_error')
                    ->label(__('bots.fields.webhook_error'))
                    ->limit(40)
                    ->placeholder('—')
                    ->color('danger'),
                TextColumn::make('time_zone')
                    ->label(__('bots.fields.time_zone'))
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('created_at')
                    ->label(__('bots.fields.created_at'))
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label(__('bots.fields.status'))
                    ->options($statuses),
                TrashedFilter::make(),
            ])
            ->recordActions([
                ViewAction::make(),
            ])
            ->toolbarActions([]);
    }
}
