<?php

declare(strict_types=1);

namespace App\Filament\Resources\Plugins\Pages;

use App\Filament\Charts\PluginUsageChart;
use App\Filament\Plugins\PluginActions;
use App\Filament\Plugins\PluginTasksWidget;
use App\Filament\Resources\Plugins\PluginResource;
use App\Models\Plugin;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Contracts\Support\Htmlable;

class ViewPlugin extends ViewRecord
{
    protected static string $resource = PluginResource::class;

    public function getTitle(): string|Htmlable
    {
        return $this->getRecordTitle();
    }

    /**
     * @return array<mixed>
     */
    protected function getHeaderActions(): array
    {
        return [
            PluginActions::sharedSettings(),
            PluginActions::uninstall(backToList: true),
        ];
    }

    /**
     * The plugin's executions and errors, across every bot it runs on (§8).
     *
     * @return array<mixed>
     */
    protected function getFooterWidgets(): array
    {
        /** @var Plugin $plugin */
        $plugin = $this->getRecord();

        return [
            PluginUsageChart::make(['slug' => $plugin->slug]),
            PluginTasksWidget::make(['slug' => $plugin->slug]),
        ];
    }
}
