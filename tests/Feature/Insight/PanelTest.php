<?php

use App\Audit\AuditLogger;
use App\Enums\UpdateResult;
use App\Filament\Pages\SystemHealthPage;
use App\Filament\Resources\AuditLogs\AuditLogResource;
use App\Filament\Resources\AuditLogs\Pages\ListAuditLogs;
use App\Filament\Resources\Bots\Pages\ViewBot;
use App\Filament\Resources\Plugins\Pages\ViewPlugin;
use App\Filament\Resources\UpdateLogs\Pages\ListUpdateLogs;
use App\Filament\Resources\UpdateLogs\Pages\ViewUpdateLog;
use App\Models\AuditLog;
use App\Models\Plugin;
use App\Models\UpdateLog;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function () {
    $this->actingAs(User::factory()->create());
});

it('lists the audit entries, and does not let the panel create one', function () {
    app(AuditLogger::class)->record('bot.paused', makeBot());

    Livewire::test(ListAuditLogs::class)->assertSuccessful();

    expect(AuditLogResource::canCreate())->toBeFalse();
});

it('lists the update log, and shows the stack trace of a failed update', function () {
    $bot = makeBot();
    $log = UpdateLog::query()->create([
        'bot_id' => $bot->id,
        'plugin_slug' => 'example',
        'command' => '/ping',
        'result' => UpdateResult::Failed->value,
        'duration_ms' => 3,
        'error_class' => RuntimeException::class,
        'error_message' => 'boom',
        'trace' => '#0 plugin.php(12): handle()',
        'created_at' => now(),
    ]);

    Livewire::test(ListUpdateLogs::class)->assertCanSeeTableRecords([$log]);

    Livewire::test(ViewUpdateLog::class, ['record' => $log->getKey()])->assertSuccessful();
});

it('shows the system health page', function () {
    Livewire::test(SystemHealthPage::class)->assertSuccessful();
});

it('shows the charts on the bot page and on the plugin page', function () {
    $bot = makeBot();
    usePlugins(['example']);
    enablePlugin($bot, 'example');
    $plugin = Plugin::query()->where('slug', 'example')->firstOrFail();

    Livewire::test(ViewBot::class, ['record' => $bot->getKey()])->assertSuccessful();

    Livewire::test(ViewPlugin::class, ['record' => $plugin->getKey()])->assertSuccessful();
});

it('audits a change to two-factor sign-in, without the secret itself', function () {
    $user = User::factory()->create();
    $user->forceFill(['app_authentication_secret' => 'top-secret-value'])->save();

    $entry = AuditLog::query()->where('action', 'user.two_factor_enabled')->sole();

    expect($entry->target_id)->toBe((string) $user->id)
        ->and(json_encode($entry->changes))->not->toContain('top-secret-value');
});
