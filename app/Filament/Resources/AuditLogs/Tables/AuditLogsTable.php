<?php

declare(strict_types=1);

namespace App\Filament\Resources\AuditLogs\Tables;

use App\Audit\Browser;
use App\Models\AuditLog;
use Filament\Forms\Components\DatePicker;
use Filament\Support\Enums\FontFamily;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

class AuditLogsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('created_at')
                    ->label(__('insight.audit.at'))
                    ->dateTime()
                    ->sortable(),

                TextColumn::make('action')
                    ->label(__('insight.audit.action'))
                    ->formatStateUsing(fn (string $state): string => self::actionLabel($state)),

                TextColumn::make('target')
                    ->label(__('insight.audit.target'))
                    ->getStateUsing(fn (AuditLog $record): string => $record->target_type === null
                        ? '—'
                        : self::targetLabel($record->target_type).' #'.$record->target_id),

                TextColumn::make('changes')
                    ->label(__('insight.audit.changes'))
                    ->getStateUsing(fn (AuditLog $record): string => self::summary($record->changes))
                    ->limit(120)
                    ->wrap()
                    ->color('gray'),

                TextColumn::make('ip')
                    ->label(__('insight.audit.ip'))
                    ->fontFamily(FontFamily::Mono)
                    ->placeholder('—'),

                TextColumn::make('user_agent')
                    ->label(__('insight.audit.agent'))
                    ->formatStateUsing(fn (?string $state): ?string => Browser::name($state))
                    ->placeholder('—'),
            ])
            ->filters([
                SelectFilter::make('action')
                    ->label(__('insight.audit.filter_action'))
                    ->options(fn (): array => AuditLog::query()
                        ->distinct()
                        ->orderBy('action')
                        ->pluck('action', 'action')
                        ->mapWithKeys(fn (mixed $action): array => is_string($action) ? [$action => self::actionLabel($action)] : [])
                        ->all()),

                SelectFilter::make('target_type')
                    ->label(__('insight.audit.filter_target'))
                    ->options(fn (): array => AuditLog::query()
                        ->whereNotNull('target_type')
                        ->distinct()
                        ->orderBy('target_type')
                        ->pluck('target_type', 'target_type')
                        ->mapWithKeys(fn (mixed $type): array => is_string($type) ? [$type => self::targetLabel($type)] : [])
                        ->all()),

                Filter::make('period')
                    ->form([
                        DatePicker::make('from')->label(__('insight.audit.filter_from')),
                        DatePicker::make('until')->label(__('insight.audit.filter_until')),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when(is_string($data['from'] ?? null) && $data['from'] !== '', fn (Builder $q): Builder => $q
                            ->where('created_at', '>=', $data['from']))
                        ->when(is_string($data['until'] ?? null) && $data['until'] !== '', fn (Builder $q): Builder => $q
                            ->where('created_at', '<', $data['until'].' 23:59:59'))),
            ])
            ->defaultSort('created_at', 'desc')
            ->emptyStateHeading(__('insight.audit.empty'));
    }

    /**
     * The name of an action. An action without a name yet shows its own key, so nothing is hidden.
     *
     * The whole list is read at once: an action's key has a dot in it, and a lookup by path would take "bot.added" for an
     * entry "added" inside "bot", and find nothing.
     */
    public static function actionLabel(string $action): string
    {
        $labels = __('insight.audit.actions');
        $label = is_array($labels) ? ($labels[$action] ?? null) : null;

        return is_string($label) ? $label : $action;
    }

    /**
     * The name of the kind of record an entry is about, such as "Bot".
     */
    public static function targetLabel(string $type): string
    {
        $labels = __('insight.audit.targets');
        $label = is_array($labels) ? ($labels[Str::snake(class_basename($type))] ?? null) : null;

        return is_string($label) ? $label : class_basename($type);
    }

    /**
     * The details of an entry as one line: "key: value" pairs, with values as JSON.
     *
     * @param  array<string, mixed>|null  $changes
     */
    private static function summary(?array $changes): string
    {
        if ($changes === null || $changes === []) {
            return '—';
        }

        $parts = [];

        foreach ($changes as $key => $value) {
            $parts[] = $key.': '.json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }

        return implode(__('app.list_separator'), $parts);
    }
}
