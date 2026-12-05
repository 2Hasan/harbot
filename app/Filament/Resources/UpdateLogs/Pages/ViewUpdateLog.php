<?php

declare(strict_types=1);

namespace App\Filament\Resources\UpdateLogs\Pages;

use App\Filament\Resources\UpdateLogs\UpdateLogResource;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Contracts\Support\Htmlable;

class ViewUpdateLog extends ViewRecord
{
    protected static string $resource = UpdateLogResource::class;

    public function getTitle(): string|Htmlable
    {
        return __('insight.update_log.view_title');
    }
}
