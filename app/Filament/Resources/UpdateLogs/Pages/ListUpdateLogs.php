<?php

declare(strict_types=1);

namespace App\Filament\Resources\UpdateLogs\Pages;

use App\Filament\Resources\UpdateLogs\UpdateLogResource;
use App\Filament\Support\HidesBreadcrumbs;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Contracts\Support\Htmlable;

class ListUpdateLogs extends ListRecords
{
    use HidesBreadcrumbs;

    protected static string $resource = UpdateLogResource::class;

    public function getSubheading(): string|Htmlable|null
    {
        return __('insight.update_log.help', ['days' => config()->integer('platform.update_log.retention_days', 30)]);
    }
}
