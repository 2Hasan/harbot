<?php

declare(strict_types=1);

namespace App\Filament\Plugins;

use App\Models\PluginTaskRun;
use App\Plugins\PluginTasks;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Support\Enums\FontFamily;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

/**
 * The scheduled tasks of one plugin (§9): each task with its schedule, its last run, its next run, and its result. A task can be run now.
 */
class PluginTasksWidget extends TableWidget
{
    public string $slug = '';

    public function table(Table $table): Table
    {
        return $table
            ->heading(__('growth.tasks.title'))
            ->records(fn (): array => $this->rows())
            ->columns([
                TextColumn::make('task')
                    ->label(__('growth.tasks.name'))
                    ->fontFamily(FontFamily::Mono),

                TextColumn::make('cron')
                    ->label(__('growth.tasks.schedule'))
                    ->fontFamily(FontFamily::Mono),

                TextColumn::make('next')
                    ->label(__('growth.tasks.next'))
                    ->dateTime()
                    ->placeholder('—'),

                TextColumn::make('last')
                    ->label(__('growth.tasks.last'))
                    ->dateTime()
                    ->placeholder('—'),

                TextColumn::make('result')
                    ->label(__('growth.tasks.result'))
                    ->badge()
                    ->extraAttributes(['class' => 'hb-status'])
                    ->formatStateUsing(fn (?string $state): string => match ($state) {
                        'ok' => __('growth.tasks.ok'),
                        'failed' => __('growth.tasks.failed'),
                        default => '—',
                    })
                    ->color(fn (?string $state): string => match ($state) {
                        'ok' => 'success',
                        'failed' => 'danger',
                        default => 'gray',
                    }),
            ])
            ->recordActions([
                Action::make('run')
                    ->label(__('growth.tasks.run_now'))
                    ->color('gray')
                    ->action(function (array $record): void {
                        $queued = app(PluginTasks::class)->runNow($this->slug, (string) $record['task']);

                        Notification::make()
                            ->success()
                            ->title(__('growth.tasks.queued', ['count' => $queued]))
                            ->send();
                    }),
            ])
            ->emptyStateHeading(__('growth.tasks.empty'))
            ->paginated(false);
    }

    /**
     * One row per task the plugin declares, with its next run across the bots that use it and its latest run.
     *
     * @return list<array{id: string, task: string, cron: string, next: ?CarbonImmutable, last: mixed, result: ?string}>
     */
    private function rows(): array
    {
        $tasks = app(PluginTasks::class);
        $rows = [];

        foreach ($tasks->definitions($this->slug) as $name => $definition) {
            $latest = PluginTaskRun::query()
                ->where('plugin_slug', $this->slug)
                ->where('task', $name)
                ->latest('ran_at')
                ->first();

            $next = null;

            foreach ($tasks->enabledBots($this->slug) as $bot) {
                $candidate = $tasks->nextRun($definition['cron'], $bot->time_zone);

                if ($candidate !== null && ($next === null || $candidate->lessThan($next))) {
                    $next = $candidate;
                }
            }

            $rows[] = [
                'id' => (string) $name,
                'task' => (string) $name,
                'cron' => $definition['cron'],
                'next' => $next,
                'last' => $latest?->ran_at,
                'result' => $latest?->status,
            ];
        }

        return $rows;
    }
}
