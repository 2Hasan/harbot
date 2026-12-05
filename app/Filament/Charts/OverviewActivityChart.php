<?php

declare(strict_types=1);

namespace App\Filament\Charts;

use App\Filament\Charts\Concerns\ChoosesPeriod;
use App\Stats\StatsSeries;
use Filament\Widgets\ChartWidget;

/**
 * Messages received and users active each day, across every bot (§12, Pages).
 */
class OverviewActivityChart extends ChartWidget
{
    use ChoosesPeriod;

    public ?string $filter = '30';

    public function getHeading(): ?string
    {
        return __('overview.activity.chart');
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
        $series = app(StatsSeries::class)->overall((int) ($this->filter ?? 30));

        return [
            'datasets' => [
                ['label' => __('overview.activity.incoming'), 'data' => $series['incoming'], 'borderColor' => '#A8761F', 'fill' => false],
                ['label' => __('overview.activity.active_users'), 'data' => $series['active_users'], 'borderColor' => '#5B6B68', 'fill' => false],
            ],
            'labels' => $series['labels'],
        ];
    }
}
