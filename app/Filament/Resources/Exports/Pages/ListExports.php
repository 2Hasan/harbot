<?php

declare(strict_types=1);

namespace App\Filament\Resources\Exports\Pages;

use App\Exports\Exporter;
use App\Filament\Resources\Exports\ExportResource;
use App\Filament\Support\HidesBreadcrumbs;
use App\Models\Bot;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Contracts\Support\Htmlable;

class ListExports extends ListRecords
{
    use HidesBreadcrumbs;

    protected static string $resource = ExportResource::class;

    public function getSubheading(): string|Htmlable|null
    {
        return __('growth.exports.help');
    }

    /**
     * @return array<int, Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('new')
                ->label(__('growth.exports.new'))
                ->modalSubmitActionLabel(__('growth.exports.submit'))
                ->color('primary')
                ->schema([
                    Select::make('kind')
                        ->label(__('growth.exports.kind'))
                        ->options([
                            Exporter::KIND_USERS => __('growth.exports.kinds.users'),
                            Exporter::KIND_CONVERSATIONS => __('growth.exports.kinds.conversations'),
                        ])
                        ->default(Exporter::KIND_USERS)
                        ->required()
                        ->live(),

                    Select::make('bot_id')
                        ->label(__('growth.exports.bot'))
                        // A paused bot keeps its data, so it can be exported too.
                        ->options(fn (): array => Bot::query()
                            ->orderBy('name')
                            ->pluck('name', 'id')
                            ->all())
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

                    TextInput::make('telegram_id')
                        ->label(__('growth.exports.telegram_id'))
                        ->helperText(__('growth.exports.telegram_id_help'))
                        ->numeric()
                        ->visible(fn (Get $get): bool => $get('kind') === Exporter::KIND_CONVERSATIONS),
                ])
                ->action(function (array $data): void {
                    $bot = is_numeric($data['bot_id'] ?? null) ? Bot::query()->find((int) $data['bot_id']) : null;

                    if ($bot === null) {
                        Notification::make()->danger()->title(__('growth.exports.bot_required'))->send();

                        return;
                    }

                    $kind = is_string($data['kind'] ?? null) ? $data['kind'] : Exporter::KIND_USERS;
                    $format = is_string($data['format'] ?? null) ? $data['format'] : 'csv';

                    app(Exporter::class)->request($kind, $format, $bot, [
                        'from' => $data['from'] ?? null,
                        'until' => $data['until'] ?? null,
                        'telegram_id' => $data['telegram_id'] ?? null,
                    ]);

                    Notification::make()->success()->title(__('growth.exports.queued'))->send();
                }),
        ];
    }
}
