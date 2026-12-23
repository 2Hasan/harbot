<?php

use App\Audit\Browser;
use App\Enums\BotStatus;
use App\Filament\Resources\AuditLogs\Tables\AuditLogsTable;
use App\Filament\Resources\Bots\BotResource;
use App\Filament\Resources\Bots\Pages\CreateBot;
use App\Filament\Resources\Plugins\Pages\ListPlugins;
use App\Models\Plugin;
use App\Models\PluginAssignment;
use App\Models\User;
use App\Plugins\PluginRegistry;
use App\Settings\GeneralSettings;
use App\Telegram\Username;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;
use Tests\Support\FakeTelegram;

it('names every action the code records, in both languages', function (string $locale) {
    app()->setLocale($locale);

    $unnamed = [];

    foreach (File::allFiles(app_path()) as $file) {
        preg_match_all("/(?:record\\(|\\? |: )'((?:login|logout|[a-z]+\\.[a-z_]+)[a-z_]*)'/", $file->getContents(), $matches);

        foreach ($matches[1] as $action) {
            if (preg_match("/record\\([^;]*'".preg_quote($action, '/')."'/", $file->getContents()) === 1 && AuditLogsTable::actionLabel($action) === $action) {
                $unnamed[] = $action;
            }
        }
    }

    expect(array_values(array_unique($unnamed)))->toBe([]);
})->with(['en', 'ar']);

it('says which browser an entry came from', function (?string $userAgent, ?string $name) {
    app()->setLocale('en');

    expect(Browser::name($userAgent))->toBe($name);
})->with([
    ['Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0 Safari/537.36', 'Chrome, Windows'],
    ['Mozilla/5.0 (Windows NT 10.0) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0 Safari/537.36 Edg/140.0', 'Edge, Windows'],
    ['Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1 (KHTML, like Gecko) Version/18.0 Safari/604.1', 'Safari, iPhone'],
    ['curl/8.5.0', 'curl/8.5.0'],
    [null, null],
]);

it('lists the bots first in the navigation, each with its state', function () {
    makeBot(['name' => 'Sales desk', 'status' => BotStatus::Active]);
    makeBot(['name' => 'Support desk', 'status' => BotStatus::Paused]);

    $this->actingAs(User::factory()->create())
        ->get('/'.config()->string('panel.path'))
        ->assertOk()
        ->assertSeeInOrder([
            'Sales desk', __('bots.status.active'),
            'Support desk', __('bots.status.paused'),
            __('bots.all'), __('navigation.manage'), __('navigation.monitor'), __('navigation.system'),
        ]);
});

it('shows the whole navigation in the language the owner chose', function () {
    app(GeneralSettings::class)->setLocale('en');

    $this->actingAs(User::factory()->create())
        ->get('/'.config()->string('panel.path'))
        ->assertSee('Monitoring')
        ->assertSee('Job queues')
        ->assertDontSee('طوابير المهام');
});

it('restores a deleted bot from the button in the notification', function () {
    $bot = makeBot();
    $bot->delete();

    Livewire::actingAs(User::factory()->create())
        ->test(CreateBot::class)
        ->dispatch('restore-bot', bot: $bot->id)
        ->assertRedirect();

    expect($bot->refresh()->trashed())->toBeFalse();
});

it('enables a new plugin on every bot from the button in the notification', function () {
    usePlugins(['startpl']);
    app(PluginRegistry::class)->sync();
    FakeTelegram::install([FakeTelegram::ok(true)]);

    $bot = makeBot();
    $plugin = Plugin::query()->where('slug', 'startpl')->sole();

    Livewire::actingAs(User::factory()->create())
        ->test(ListPlugins::class)
        ->dispatch('enable-plugin-everywhere', plugin: $plugin->id)
        ->assertNotified();

    expect(PluginAssignment::query()->where('bot_id', $bot->id)->where('plugin_id', $plugin->id)->sole()->enabled)->toBeTrue();
});

it('shows the installer in a language as soon as it is chosen', function () {
    $this->get('/install?locale=en')->assertOk()->assertSee('Install Harbot')->assertSee('dir="ltr"', false);
    $this->get('/install?locale=ar')->assertOk()->assertSee('تثبيت Harbot')->assertSee('dir="rtl"', false);
});

it('keeps the sign before a username in its place in Arabic text', function () {
    expect(Username::display('harbot_demo_bot'))->toBe("\u{200E}@harbot_demo_bot")
        ->and(Username::display(null))->toBeNull();
});

it('shows western digits and a readable date on the Arabic bot page', function () {
    $bot = makeBot(['webhook_pending_updates' => 12]);
    $bot->forceFill(['created_at' => '2026-12-05 16:59:00'])->save();

    $this->actingAs(User::factory()->create())
        ->get(BotResource::getUrl('view', ['record' => $bot]))
        ->assertSee('12')
        ->assertDontSee('١٢')
        ->assertSee('5 ديسمبر 2026 16:59');
});

it('marks a bot in the navigation when Telegram refused it in the last day', function () {
    $this->actingAs(User::factory()->create());
    makeBot(['name' => 'Refused bot', 'webhook_last_error' => 'The token is not valid.', 'webhook_last_error_at' => now()->subHour()]);
    makeBot(['name' => 'Old error bot', 'webhook_last_error' => 'Old', 'webhook_last_error_at' => now()->subDays(3)]);

    $states = [];

    foreach (BotResource::getNavigationItems() as $item) {
        $label = $item->getLabel();
        $states[is_string($label) ? $label : $label->toHtml()] = $item->getBadge();
    }

    expect($states['Refused bot'])->toBe('خطأ')
        ->and($states['Old error bot'])->toBe('نشط');
});
