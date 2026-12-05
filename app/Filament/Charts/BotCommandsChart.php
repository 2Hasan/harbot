<?php

declare(strict_types=1);

namespace App\Filament\Charts;

use App\Filament\Charts\Concerns\ChoosesPeriod;
use App\Models\Bot;
use App\Stats\StatsSeries;
use Filament\Widgets\ChartWidget;

/**
 * Command executions and their errors per day for one bot (§8).
 */
class BotCommandsChart extends ChartWidget
{
    use ChoosesPeriod;

    public ?Bot $record = null;

    public ?string $filter = '30';

    public function getHeading(): ?string
    {
        return __('insight.charts.commands');
    }

    protected function getType(): string
    {
        return 'bar';
    }

    /**
     * @return array<string, mixed>
     */
    protected function getData(): array
    {
        if ($this->record === null) {
            return ['datasets' => [], 'labels' => []];
        }

        $series = app(StatsSeries::class)->bot($this->record, (int) ($this->filter ?? 30));

        return [
            'datasets' => [
                ['label' => __('insight.charts.executions'), 'data' => $series['executions'], 'backgroundColor' => '#5B6B68'],
                ['label' => __('insight.charts.errors'), 'data' => $series['errors'], 'backgroundColor' => '#B02A20'],
            ],
            'labels' => $series['labels'],
        ];
    }
}
