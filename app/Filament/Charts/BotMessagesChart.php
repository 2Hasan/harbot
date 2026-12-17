<?php

declare(strict_types=1);

namespace App\Filament\Charts;

use App\Design\Palette;
use App\Filament\Charts\Concerns\ChoosesPeriod;
use App\Models\Bot;
use App\Stats\StatsSeries;
use Filament\Widgets\ChartWidget;

/**
 * Incoming and outgoing messages per day for one bot (§8). The period is chosen in the chart.
 */
class BotMessagesChart extends ChartWidget
{
    use ChoosesPeriod;

    public ?Bot $record = null;

    public ?string $filter = '30';

    public function getHeading(): ?string
    {
        return __('insight.charts.messages');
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
                ['label' => __('insight.charts.incoming'), 'data' => $series['incoming'], 'backgroundColor' => Palette::CHART_MAIN],
                ['label' => __('insight.charts.outgoing'), 'data' => $series['outgoing'], 'backgroundColor' => Palette::CHART_SECOND],
            ],
            'labels' => $series['labels'],
        ];
    }
}
