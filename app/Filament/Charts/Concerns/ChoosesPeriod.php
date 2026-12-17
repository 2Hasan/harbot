<?php

declare(strict_types=1);

namespace App\Filament\Charts\Concerns;

/**
 * The period choices every statistics chart offers (§8): 7, 30, or 90 days.
 */
trait ChoosesPeriod
{
    /**
     * @return array<int|string, string>
     */
    protected function getFilters(): ?array
    {
        return [
            '7' => $this->periodLabel('insight.charts.period_7'),
            '30' => $this->periodLabel('insight.charts.period_30'),
            '90' => $this->periodLabel('insight.charts.period_90'),
        ];
    }

    /**
     * Every chart here counts things, so the scale starts at zero and has whole steps, even for a week with no activity.
     *
     * @return array<string, mixed>
     */
    protected function getOptions(): array
    {
        return [
            'scales' => [
                'x' => ['grid' => ['display' => false]],
                'y' => ['min' => 0, 'suggestedMax' => 4, 'ticks' => ['precision' => 0]],
            ],
            'elements' => ['point' => ['radius' => 2]],
        ];
    }

    private function periodLabel(string $key): string
    {
        $label = __($key);

        return is_string($label) ? $label : $key;
    }
}
