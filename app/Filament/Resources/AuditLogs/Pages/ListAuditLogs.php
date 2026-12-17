<?php

declare(strict_types=1);

namespace App\Filament\Resources\AuditLogs\Pages;

use App\Filament\Resources\AuditLogs\AuditLogResource;
use App\Filament\Support\HidesBreadcrumbs;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Contracts\Support\Htmlable;

class ListAuditLogs extends ListRecords
{
    use HidesBreadcrumbs;

    protected static string $resource = AuditLogResource::class;

    public function getSubheading(): string|Htmlable|null
    {
        return __('insight.audit.help');
    }
}
