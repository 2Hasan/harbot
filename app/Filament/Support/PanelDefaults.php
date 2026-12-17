<?php

declare(strict_types=1);

namespace App\Filament\Support;

use Filament\Actions\Action;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

/**
 * What every table in the panel shares (§12). Filament's own defaults show a cross on an empty table, as if something had
 * failed, and a "0" on the filter button when nothing is filtered.
 */
final class PanelDefaults
{
    /** "5 Dec 2026 16:59", which reads correctly in English and in Arabic. */
    private const DATE_TIME = 'j M Y H:i';

    public static function register(): void
    {
        // Western digits in both languages, so numbers line up and match the dates beside them (§12, Typography).
        Schema::configureUsing(fn (Schema $schema): Schema => $schema
            ->defaultNumberLocale('en')
            ->defaultDateTimeDisplayFormat(self::DATE_TIME));

        Table::configureUsing(fn (Table $table): Table => $table
            ->defaultNumberLocale('en')
            ->defaultDateTimeDisplayFormat(self::DATE_TIME)
            ->emptyStateIcon(Heroicon::OutlinedInbox)
            ->filtersTriggerAction(fn (Action $action): Action => $action->extraAttributes([
                'class' => ($action->getTable()?->getActiveFiltersCount() ?? 0) === 0 ? 'hb-no-count' : '',
            ])));
    }
}
