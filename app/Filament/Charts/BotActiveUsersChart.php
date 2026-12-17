<?php

declare(strict_types=1);

namespace App\Filament\Charts;

use App\Design\Palette;
use App\Filament\Charts\Concerns\ChoosesPeriod;
use App\Models\Bot;
use App\Stats\StatsSeries;
use Filament\Widgets\ChartWidget;

/**
 * Users who wrote to one bot each day (§8).
 */
class BotActiveUsersChart extends ChartWidget
{
    use ChoosesPeriod;

    public ?Bot $record = null;

    public ?string $filter = '30';

    public function getHeading(): ?string
    {
        return __('insight.charts.active_users');
    }

    protected function getType(): string
    {
        return 'line';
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
                ['label' => __('insight.charts.active_users'), 'data' => $series['active_users'], 'borderColor' => Palette::CHART_MAIN, 'fill' => false],
            ],
            'labels' => $series['labels'],
        ];
    }
}
