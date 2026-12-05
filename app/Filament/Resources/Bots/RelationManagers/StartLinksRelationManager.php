<?php

declare(strict_types=1);

namespace App\Filament\Resources\Bots\RelationManagers;

use App\Models\Bot;
use App\Models\StartLink;
use App\Telegram\StartLinks;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Enums\FontFamily;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * The bot's start links (§9): each tracking link with the users it brought in, and how many of them are still active.
 */
class StartLinksRelationManager extends RelationManager
{
    protected static string $relationship = 'startLinks';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('growth.start_links.title');
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->withCount([
                'botUsers as new_users',
                'botUsers as active_7_users' => fn (Builder $users): Builder => $users
                    ->whereRaw("last_seen_at >= first_seen_at + interval '7 days'"),
                'botUsers as active_30_users' => fn (Builder $users): Builder => $users
                    ->whereRaw("last_seen_at >= first_seen_at + interval '30 days'"),
            ]))
            ->columns([
                TextColumn::make('name')
                    ->label(__('growth.start_links.name'))
                    ->searchable(),

                TextColumn::make('payload')
                    ->label(__('growth.start_links.payload'))
                    ->fontFamily(FontFamily::Mono)
                    ->copyable(),

                TextColumn::make('link')
                    ->label(__('growth.start_links.link'))
                    ->getStateUsing(fn (StartLink $record): string => $record->url() ?? '—')
                    ->copyable()
                    ->limit(48),

                TextColumn::make('new_users')
                    ->label(__('growth.start_links.new_users'))
                    ->numeric(),

                TextColumn::make('active_7_users')
                    ->label(__('growth.start_links.active_7'))
                    ->numeric(),

                TextColumn::make('active_30_users')
                    ->label(__('growth.start_links.active_30'))
                    ->numeric(),

                TextColumn::make('created_at')
                    ->label(__('growth.start_links.created'))
                    ->dateTime(),
            ])
            ->headerActions([
                $this->createAction(),
            ])
            ->recordActions([
                DeleteAction::make()
                    ->requiresConfirmation()
                    ->modalDescription(__('growth.start_links.confirm_delete')),
            ])
            ->defaultSort('created_at', 'desc')
            ->emptyStateHeading(__('growth.start_links.empty'))
            ->emptyStateActions([
                $this->createAction(),
            ]);
    }

    /**
     * The action that creates a link. It is offered in the header and, while the list is empty, in its place.
     */
    private function createAction(): CreateAction
    {
        return CreateAction::make()
            ->label(__('growth.start_links.create'))
            ->schema([
                TextInput::make('name')
                    ->label(__('growth.start_links.name'))
                    ->helperText(__('growth.start_links.name_help'))
                    ->required()
                    ->maxLength(120),
            ])
            ->using(function (array $data): StartLink {
                $owner = $this->getOwnerRecord();
                assert($owner instanceof Bot);

                return app(StartLinks::class)->create(
                    $owner,
                    is_string($data['name'] ?? null) ? $data['name'] : '',
                );
            });
    }
}
