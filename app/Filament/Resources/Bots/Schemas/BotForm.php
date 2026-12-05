<?php

declare(strict_types=1);

namespace App\Filament\Resources\Bots\Schemas;

use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

/**
 * Adding a bot asks for the token only. Everything else comes from Telegram (§3).
 */
class BotForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('token')
                    ->label(__('bots.fields.token'))
                    ->helperText(__('bots.fields.token_help'))
                    ->password()
                    ->revealable()
                    ->required()
                    ->autocomplete('off')
                    ->maxLength(100)
                    ->regex('/^\d+:[\w-]+$/')
                    ->validationMessages([
                        'regex' => __('bots.errors.token_format'),
                    ]),
            ]);
    }
}
