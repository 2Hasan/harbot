<?php

declare(strict_types=1);

namespace App\Filament\Resources\Bots\Pages;

use App\Filament\Resources\Bots\BotResource;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Select;
use Filament\Resources\Pages\EditRecord;
use Filament\Schemas\Schema;

class EditBot extends EditRecord
{
    protected static string $resource = BotResource::class;

    /**
     * Only the time zone is editable here. Name and username come from Telegram, and the token is replaced
     * from the view page (§3).
     */
    public function form(Schema $schema): Schema
    {
        $zones = timezone_identifiers_list();

        return $schema->components([
            Select::make('time_zone')
                ->label(__('bots.fields.time_zone'))
                ->options(array_combine($zones, $zones))
                ->searchable()
                ->required(),
        ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            ViewAction::make(),
        ];
    }
}
