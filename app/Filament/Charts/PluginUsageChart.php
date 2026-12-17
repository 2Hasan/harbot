<?php

declare(strict_types=1);

namespace App\Filament\Charts;

use App\Design\Palette;
use App\Filament\Charts\Concerns\ChoosesPeriod;
use App\Stats\StatsSeries;
use Filament\Widgets\ChartWidget;

/**
 * Executions and errors of one plugin per day, across every bot it runs on (§8).
 */
class PluginUsageChart extends ChartWidget
{
    use ChoosesPeriod;

    public string $slug = '';

    public ?string $filter = '30';

    public function getHeading(): ?string
    {
        return __('insight.charts.plugin_usage');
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
        $series = app(StatsSeries::class)->plugin($this->slug, (int) ($this->filter ?? 30));

        return [
            'datasets' => [
                ['label' => __('insight.charts.executions'), 'data' => $series['executions'], 'backgroundColor' => Palette::CHART_MAIN],
                ['label' => __('insight.charts.errors'), 'data' => $series['errors'], 'backgroundColor' => Palette::CHART_ERROR],
            ],
            'labels' => $series['labels'],
        ];
    }
}
