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

    private function periodLabel(string $key): string
    {
        $label = __($key);

        return is_string($label) ? $label : $key;
    }
}
