<?php

declare(strict_types=1);

namespace App\Filament\Resources\UpdateLogs\Tables;

use App\Enums\UpdateResult;
use App\Models\Bot;
use App\Models\UpdateLog;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Support\Enums\FontFamily;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class UpdateLogsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('created_at')
                    ->label(__('insight.update_log.at'))
                    ->dateTime()
                    ->sortable(),

                TextColumn::make('bot.name')
                    ->label(__('insight.update_log.bot')),

                TextColumn::make('plugin_slug')
                    ->label(__('insight.update_log.plugin'))
                    ->placeholder('—'),

                TextColumn::make('command')
                    ->label(__('insight.update_log.command'))
                    ->fontFamily(FontFamily::Mono)
                    ->placeholder('—'),

                TextColumn::make('result')
                    ->label(__('insight.update_log.result'))
                    ->badge()
                    ->extraAttributes(['class' => 'hb-status'])
                    ->formatStateUsing(fn (UpdateResult $state): string => $state->label())
                    ->color(fn (UpdateResult $state): string => match ($state) {
                        UpdateResult::Failed => 'danger',
                        UpdateResult::Handled => 'success',
                        default => 'gray',
                    }),

                TextColumn::make('duration_ms')
                    ->label(__('insight.update_log.duration'))
                    ->formatStateUsing(fn (int $state): string => __('insight.update_log.milliseconds', ['value' => $state])),

                TextColumn::make('error_message')
                    ->label(__('insight.update_log.error'))
                    ->limit(80)
                    ->placeholder('—'),
            ])
            ->filters([
                SelectFilter::make('bot_id')
                    ->label(__('insight.update_log.filter_bot'))
                    ->options(fn (): array => Bot::query()->withTrashed()->orderBy('name')->pluck('name', 'id')->all()),

                SelectFilter::make('plugin_slug')
                    ->label(__('insight.update_log.filter_plugin'))
                    ->options(fn (): array => UpdateLog::query()
                        ->whereNotNull('plugin_slug')
                        ->distinct()
                        ->orderBy('plugin_slug')
                        ->pluck('plugin_slug', 'plugin_slug')
                        ->all()),

                SelectFilter::make('result')
                    ->label(__('insight.update_log.filter_result'))
                    ->options(fn (): array => collect(UpdateResult::cases())
                        ->mapWithKeys(fn (UpdateResult $result): array => [$result->value => $result->label()])
                        ->all()),

                Filter::make('period')
                    ->form([
                        DatePicker::make('from')->label(__('insight.update_log.filter_from')),
                        DatePicker::make('until')->label(__('insight.update_log.filter_until')),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when(is_string($data['from'] ?? null) && $data['from'] !== '', fn (Builder $q): Builder => $q
                            ->where('created_at', '>=', $data['from']))
                        ->when(is_string($data['until'] ?? null) && $data['until'] !== '', fn (Builder $q): Builder => $q
                            ->where('created_at', '<', $data['until'].' 23:59:59'))),
            ])
            ->recordActions([
                ViewAction::make(),
            ])
            ->defaultSort('created_at', 'desc')
            ->emptyStateHeading(__('insight.update_log.empty'));
    }
}
