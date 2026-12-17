<?php

use App\Filament\Pages\BackupsPage;
use App\Models\User;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\QueuedCommand;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

it('backs up the database and the plugins, and keeps seven days and four weeks', function () {
    expect(config('backup.backup.source.files.include'))->toBe([storage_path('plugins')])
        ->and(config('backup.backup.source.databases'))->toBe(['pgsql'])
        ->and(config('backup.backup.destination.disks'))->toContain('local')
        ->and(config('backup.cleanup.default_strategy.keep_all_backups_for_days'))->toBe(7)
        ->and(config('backup.cleanup.default_strategy.keep_daily_backups_for_days'))->toBe(0)
        ->and(config('backup.cleanup.default_strategy.keep_weekly_backups_for_weeks'))->toBe(4);
});

it('schedules the daily backup, its cleanup, and the webhook checks', function () {
    $events = collect(app(Schedule::class)->events());

    $backup = $events->first(fn (Event $event): bool => str_contains((string) $event->command, 'backup:run'));
    $clean = $events->first(fn (Event $event): bool => str_contains((string) $event->command, 'backup:clean'));
    $check = $events->first(fn (Event $event): bool => str_contains((string) $event->command, 'bot:check-webhooks'));

    expect($backup?->expression)->toBe('30 2 * * *')
        ->and($clean?->expression)->toBe('0 3 * * *')
        ->and($check?->expression)->toBe('*/5 * * * *');
});

it('lists the backups in the backup folder', function () {
    Storage::fake('local');
    $this->actingAs(User::factory()->create());

    $folder = config()->string('backup.backup.name');
    Storage::disk('local')->put($folder.'/2026-12-04-02-30-00.zip', 'older');
    Storage::disk('local')->put($folder.'/2026-12-05-02-30-00.zip', 'newer');

    Livewire::test(BackupsPage::class)
        ->assertSee('2026-12-05-02-30-00.zip')
        ->assertSee('2026-12-04-02-30-00.zip');
});

it('downloads a backup from the folder', function () {
    Storage::fake('local');
    $this->actingAs(User::factory()->create());

    $folder = config()->string('backup.backup.name');
    $path = $folder.'/2026-12-05-02-30-00.zip';
    Storage::disk('local')->put($path, 'backup bytes');

    Livewire::test(BackupsPage::class)
        ->call('download', $path)
        ->assertFileDownloaded('2026-12-05-02-30-00.zip');
});

it('refuses to download a file outside the backup folder', function () {
    Storage::fake('local');
    $this->actingAs(User::factory()->create());

    Storage::disk('local')->put('secret.txt', 'not a backup');

    // Called on the page itself, because Livewire turns an exception raised inside a component call into a response.
    expect(fn () => app(BackupsPage::class)->download('secret.txt'))
        ->toThrow(NotFoundHttpException::class);
});

it('starts a backup on the queue when asked from the panel', function () {
    Queue::fake();
    $this->actingAs(User::factory()->create());

    Livewire::test(BackupsPage::class)->call('backUpNow');

    Queue::assertPushed(QueuedCommand::class);
});

it('knows every notification of the backup package, so a good backup is never reported as failed', function () {
    $classes = array_map(
        fn (string $file): string => 'Spatie\\Backup\\Notifications\\Notifications\\'.basename($file, '.php'),
        glob(base_path('vendor/spatie/laravel-backup/src/Notifications/Notifications/*.php')) ?: [],
    );

    expect($classes)->not->toBeEmpty()
        ->and(array_diff($classes, array_keys(config()->array('backup.notifications.notifications'))))->toBe([]);
});
