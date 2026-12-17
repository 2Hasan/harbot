<?php

declare(strict_types=1);

namespace App\Filament\Resources\Exports\Tables;

use App\Models\Export;
use Filament\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class ExportsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('created_at')
                    ->label(__('growth.exports.created'))
                    ->dateTime()
                    ->sortable(),

                TextColumn::make('kind')
                    ->label(__('growth.exports.kind'))
                    ->formatStateUsing(fn (string $state): string => __('growth.exports.kinds.'.$state)),

                TextColumn::make('bot.name')
                    ->label(__('growth.exports.bot'))
                    ->placeholder('—'),

                TextColumn::make('format')
                    ->label(__('growth.exports.format'))
                    ->formatStateUsing(fn (string $state): string => strtoupper($state)),

                TextColumn::make('status')
                    ->label(__('growth.exports.status.label'))
                    ->badge()
                    ->extraAttributes(['class' => 'hb-status'])
                    ->formatStateUsing(fn (string $state): string => __('growth.exports.status.'.$state))
                    ->color(fn (string $state): string => match ($state) {
                        Export::READY => 'success',
                        Export::FAILED => 'danger',
                        default => 'gray',
                    }),

                TextColumn::make('expires_at')
                    ->label(__('growth.exports.expires'))
                    ->dateTime()
                    ->placeholder('—'),

                TextColumn::make('error')
                    ->label(__('growth.exports.error'))
                    ->limit(60)
                    ->placeholder('—'),
            ])
            ->recordActions([
                Action::make('download')
                    ->label(__('growth.exports.download'))
                    ->color('primary')
                    ->visible(fn (Export $record): bool => $record->isReady())
                    ->url(fn (Export $record): string => route('exports.download', ['export' => $record])),
            ])
            ->defaultSort('created_at', 'desc')
            ->poll('5s')
            ->emptyStateHeading(__('growth.exports.empty'))
            ->emptyStateDescription(__('growth.exports.empty_help'));
    }
}
