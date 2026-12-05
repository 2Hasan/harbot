<?php

declare(strict_types=1);

namespace App\Filament\Resources\Broadcasts\Schemas;

use App\Broadcasts\Audience;
use App\Broadcasts\AudienceFilters;
use App\Broadcasts\BroadcastContent;
use App\Broadcasts\BroadcastSender;
use App\Broadcasts\TelegramHtml;
use App\Enums\BotStatus;
use App\Models\Bot;
use App\Models\Tag;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Support\HtmlString;

/**
 * The composer's fields (§7): the message, the audience, and when to send. The preview and the recipient count update as the operator types.
 */
class BroadcastForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('broadcasts.sections.message'))
                    ->schema([
                        Select::make('bot_id')
                            ->label(__('broadcasts.fields.bot'))
                            ->options(fn (): array => Bot::query()
                                ->where('status', BotStatus::Active->value)
                                ->orderBy('name')
                                ->pluck('name', 'id')
                                ->all())
                            ->searchable()
                            ->required()
                            ->live(),

                        Textarea::make('text')
                            ->label(__('broadcasts.fields.text'))
                            ->helperText(__('broadcasts.fields.text_help'))
                            ->rows(6)
                            ->maxLength(BroadcastContent::TEXT_LIMIT)
                            ->required()
                            ->live(onBlur: true),

                        FileUpload::make('photo_path')
                            ->label(__('broadcasts.fields.photo'))
                            ->helperText(__('broadcasts.fields.photo_help'))
                            ->image()
                            ->acceptedFileTypes(['image/jpeg', 'image/png'])
                            ->maxSize(5120)
                            ->disk(BroadcastSender::DISK)
                            ->directory('broadcasts')
                            ->visibility('private')
                            ->live(),

                        Repeater::make('buttons')
                            ->label(__('broadcasts.fields.buttons'))
                            ->helperText(__('broadcasts.fields.buttons_help'))
                            ->schema([
                                TextInput::make('text')
                                    ->label(__('broadcasts.fields.button_text'))
                                    ->maxLength(BroadcastContent::BUTTON_TEXT_LIMIT)
                                    ->required(),
                                TextInput::make('url')
                                    ->label(__('broadcasts.fields.button_url'))
                                    ->url()
                                    ->maxLength(500)
                                    ->required(),
                            ])
                            ->defaultItems(0)
                            ->maxItems(BroadcastContent::MAX_BUTTONS)
                            ->addActionLabel(__('broadcasts.fields.add_button')),

                        Placeholder::make('preview')
                            ->label(__('broadcasts.fields.preview'))
                            ->content(fn (Get $get): HtmlString => new HtmlString(
                                TelegramHtml::render(self::text($get)),
                            )),
                    ]),

                Section::make(__('broadcasts.sections.audience'))
                    ->schema([
                        TextInput::make('last_seen_days')
                            ->label(__('broadcasts.fields.last_seen_days'))
                            ->helperText(__('broadcasts.fields.last_seen_days_help'))
                            ->numeric()
                            ->integer()
                            ->minValue(1)
                            ->maxValue(AudienceFilters::MAX_DAYS)
                            ->live(onBlur: true),

                        TextInput::make('language')
                            ->label(__('broadcasts.fields.language'))
                            ->helperText(__('broadcasts.fields.language_help'))
                            ->maxLength(5)
                            ->live(onBlur: true),

                        Select::make('include_tags')
                            ->label(__('broadcasts.fields.include_tags'))
                            ->multiple()
                            ->options(fn (Get $get): array => self::tags($get))
                            ->live(),

                        Select::make('exclude_tags')
                            ->label(__('broadcasts.fields.exclude_tags'))
                            ->multiple()
                            ->options(fn (Get $get): array => self::tags($get))
                            ->live(),

                        Placeholder::make('audience_count')
                            ->label(__('broadcasts.fields.audience'))
                            ->content(fn (Get $get): string => self::audienceText($get)),
                    ]),

                Section::make(__('broadcasts.sections.schedule'))
                    ->schema([
                        DateTimePicker::make('send_at')
                            ->label(__('broadcasts.fields.send_at'))
                            ->seconds(false)
                            ->helperText(fn (Get $get): string => __('broadcasts.fields.send_at_help', [
                                'zone' => self::zone($get),
                            ])),
                    ]),
            ]);
    }

    private static function text(Get $get): string
    {
        $text = $get('text');

        return is_string($text) ? $text : '';
    }

    private static function zone(Get $get): string
    {
        $bot = self::bot($get);

        return $bot === null ? '—' : $bot->time_zone;
    }

    private static function bot(Get $get): ?Bot
    {
        $id = $get('bot_id');

        return is_numeric($id) ? Bot::query()->find((int) $id) : null;
    }

    /**
     * @return array<int, string>
     */
    private static function tags(Get $get): array
    {
        $bot = self::bot($get);

        if ($bot === null) {
            return [];
        }

        /** @var array<int, string> $tags */
        $tags = Tag::query()
            ->where('bot_id', $bot->id)
            ->orderBy('name')
            ->pluck('name', 'id')
            ->all();

        return $tags;
    }

    private static function audienceText(Get $get): string
    {
        $bot = self::bot($get);

        if ($bot === null) {
            return __('broadcasts.fields.pick_bot');
        }

        $filters = AudienceFilters::fromArray([
            'last_seen_days' => $get('last_seen_days'),
            'language' => $get('language'),
            'include_tags' => $get('include_tags'),
            'exclude_tags' => $get('exclude_tags'),
        ]);

        $problem = $filters->problem();

        if ($problem !== null) {
            return $problem;
        }

        return __('broadcasts.fields.audience_count', ['count' => app(Audience::class)->count($bot, $filters)]);
    }
}
