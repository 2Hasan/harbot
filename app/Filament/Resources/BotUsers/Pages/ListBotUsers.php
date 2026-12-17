<?php

declare(strict_types=1);

namespace App\Filament\Resources\BotUsers\Pages;

use App\Exports\Exporter;
use App\Filament\Resources\BotUsers\BotUserResource;
use App\Filament\Support\HidesBreadcrumbs;
use App\Models\Bot;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Contracts\Support\Htmlable;

/**
 * The users of every bot. An export is for one bot at a time, since each bot has its own users and time zone.
 */
class ListBotUsers extends ListRecords
{
    use HidesBreadcrumbs;

    protected static string $resource = BotUserResource::class;

    public function getSubheading(): string|Htmlable|null
    {
        return __('users.list.help');
    }

    /**
     * @return array<int, Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('export')
                ->label(__('users.list.export'))
                ->color('gray')
                ->schema([
                    Select::make('bot_id')
                        ->label(__('users.list.export_bot'))
                        ->options(fn (): array => Bot::query()
                            ->orderBy('name')
                            ->pluck('name', 'id')
                            ->all())
                        ->searchable()
                        ->required(),

                    Select::make('format')
                        ->label(__('growth.exports.format'))
                        ->options(['csv' => 'CSV', 'xlsx' => 'Excel (XLSX)'])
                        ->default('csv')
                        ->required(),

                    DatePicker::make('from')
                        ->label(__('growth.exports.from')),

                    DatePicker::make('until')
                        ->label(__('growth.exports.until')),
                ])
                ->action(function (array $data): void {
                    $bot = is_numeric($data['bot_id'] ?? null) ? Bot::query()->find((int) $data['bot_id']) : null;

                    if ($bot === null) {
                        Notification::make()->danger()->title(__('growth.exports.bot_required'))->send();

                        return;
                    }

                    $format = is_string($data['format'] ?? null) ? $data['format'] : 'csv';

                    app(Exporter::class)->request(Exporter::KIND_USERS, $format, $bot, [
                        'from' => $data['from'] ?? null,
                        'until' => $data['until'] ?? null,
                    ]);

                    Notification::make()->success()->title(__('growth.exports.queued'))->send();
                }),
        ];
    }
}
