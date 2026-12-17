<?php

declare(strict_types=1);

namespace App\Filament\Resources\Bots\Pages;

use App\Filament\Resources\Bots\BotResource;
use App\Filament\Support\HidesBreadcrumbs;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListBots extends ListRecords
{
    use HidesBreadcrumbs;

    protected static string $resource = BotResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label(__('bots.add')),
        ];
    }
}
