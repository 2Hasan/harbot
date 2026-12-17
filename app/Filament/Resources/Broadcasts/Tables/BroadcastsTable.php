<?php

declare(strict_types=1);

namespace App\Filament\Resources\Broadcasts\Tables;

use App\Enums\BroadcastStatus;
use App\Filament\Resources\Broadcasts\BroadcastResource;
use App\Models\Broadcast;
use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Str;

class BroadcastsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('bot.name')
                    ->label(__('broadcasts.fields.bot')),

                TextColumn::make('message')
                    ->label(__('broadcasts.fields.text'))
                    ->getStateUsing(fn (Broadcast $record): string => Str::limit(
                        trim(strip_tags($record->contentValue()->text)),
                        60,
                    )),

                TextColumn::make('status')
                    ->label(__('broadcasts.fields.status'))
                    ->badge()
                    ->extraAttributes(['class' => 'hb-status'])
                    ->formatStateUsing(fn (BroadcastStatus $state): string => $state->label())
                    ->color(fn (BroadcastStatus $state): string => $state->color()),

                TextColumn::make('progress')
                    ->label(__('broadcasts.fields.progress'))
                    ->getStateUsing(fn (Broadcast $record): string => $record->sent + $record->failed + $record->blocked
                        .' / '.$record->total),

                TextColumn::make('scheduled_at')
                    ->label(__('broadcasts.fields.send_at'))
                    ->dateTime()
                    ->placeholder('—'),

                TextColumn::make('created_at')
                    ->label(__('broadcasts.fields.created_at'))
                    ->dateTime(),
            ])
            ->defaultSort('created_at', 'desc')
            ->emptyStateHeading(__('broadcasts.panel.empty'))
            ->emptyStateDescription(__('broadcasts.panel.empty_help'))
            ->emptyStateActions([
                Action::make('new')
                    ->label(__('broadcasts.panel.new'))
                    ->icon(Heroicon::OutlinedPlus)
                    ->url(BroadcastResource::getUrl('create')),
            ]);
    }
}
