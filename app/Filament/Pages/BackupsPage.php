<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The backups that exist, with their size and date, a download for each, and "back up now" (§6).
 *
 * Only files in the backup folder are listed or downloaded. A requested path is checked against that list first.
 */
class BackupsPage extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArchiveBox;

    protected static ?int $navigationSort = 30;

    protected static ?string $slug = 'backups';

    protected string $view = 'filament.pages.backups';

    public static function getNavigationGroup(): ?string
    {
        return __('navigation.system');
    }

    public static function getNavigationLabel(): string|Htmlable
    {
        return __('operations.panel.backups_nav');
    }

    public function getTitle(): string|Htmlable
    {
        return __('operations.panel.backups_title');
    }

    public function getSubheading(): string|Htmlable|null
    {
        return __('operations.panel.backups_help');
    }

    /**
     * @return array<int, Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('back_up')
                ->label(__('operations.panel.back_up_now'))
                ->color('primary')
                ->action(fn () => $this->backUpNow()),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        return ['backups' => $this->backups()];
    }

    /**
     * Starts a backup on the queue, so the panel does not wait for it.
     */
    public function backUpNow(): void
    {
        Artisan::queue('backup:run');

        Notification::make()->success()->title(__('operations.panel.backup_queued'))->send();
    }

    public function download(string $path): StreamedResponse
    {
        abort_unless(in_array($path, array_column($this->backups(), 'path'), true), 404);

        return Storage::disk($this->disk())->download($path);
    }

    /**
     * @return list<array{path: string, name: string, size: int, date: int}>
     */
    private function backups(): array
    {
        $disk = Storage::disk($this->disk());
        $folder = config()->string('backup.backup.name');

        $backups = [];

        foreach ($disk->files($folder) as $path) {
            if (! str_ends_with($path, '.zip')) {
                continue;
            }

            $backups[] = [
                'path' => $path,
                'name' => basename($path),
                'size' => $disk->size($path),
                'date' => $disk->lastModified($path),
            ];
        }

        usort($backups, fn (array $a, array $b): int => $b['date'] <=> $a['date']);

        return $backups;
    }

    private function disk(): string
    {
        $disks = config('backup.backup.destination.disks');

        return is_array($disks) && is_string($disks[0] ?? null) ? $disks[0] : 'local';
    }
}
