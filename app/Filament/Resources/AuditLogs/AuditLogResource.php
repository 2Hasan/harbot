<?php

declare(strict_types=1);

namespace App\Filament\Resources\AuditLogs;

use App\Filament\Resources\AuditLogs\Pages\ListAuditLogs;
use App\Filament\Resources\AuditLogs\Tables\AuditLogsTable;
use App\Models\AuditLog;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * The audit log (§8). Read-only: every panel action and sign-in is recorded, and no entry can be changed or removed from the panel.
 */
class AuditLogResource extends Resource
{
    protected static ?int $navigationSort = 30;

    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?string $model = AuditLog::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldCheck;

    public static function table(Table $table): Table
    {
        return AuditLogsTable::configure($table);
    }

    public static function getNavigationGroup(): ?string
    {
        return __('navigation.monitor');
    }

    public static function getNavigationLabel(): string
    {
        return __('insight.audit.navigation');
    }

    public static function getModelLabel(): string
    {
        return __('insight.audit.navigation');
    }

    public static function getPluralModelLabel(): string
    {
        return __('insight.audit.navigation');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAuditLogs::route('/'),
        ];
    }
}
