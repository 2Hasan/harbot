<?php

use App\Filament\Resources\Bots\Pages\ViewBot;
use App\Filament\Resources\Bots\RelationManagers\PluginsRelationManager;
use App\Filament\Resources\Plugins\Pages\ViewPlugin;
use App\Models\Plugin;
use App\Models\PluginAssignment;
use App\Models\User;
use App\Plugins\PluginAssignments;
use App\Plugins\PluginRegistry;
use Livewire\Livewire;
use Tests\Support\FakeTelegram;

beforeEach(function () {
    config(['plugins.restart_workers' => false]);
    usePlugins(['example', 'settingsplug']);
    app(PluginRegistry::class)->sync();
});

it('lists the installed plugins on the bot page, with their state', function () {
    $this->actingAs(User::factory()->create());

    $bot = makeBot();
    app(PluginAssignments::class)->ensureFor($bot);

    Livewire::test(PluginsRelationManager::class, [
        'ownerRecord' => $bot,
        'pageClass' => ViewBot::class,
    ])
        ->assertSuccessful()
        ->assertSee('مثال')
        ->assertSee('إعدادات');
});

it('shows the plugin page with its README', function () {
    $this->actingAs(User::factory()->create());

    $plugin = Plugin::query()->where('slug', 'example')->firstOrFail();

    Livewire::test(ViewPlugin::class, ['record' => $plugin->getKey()])
        ->assertSuccessful()
        ->assertSee('إضافة تجريبية تبيّن');
});

it('switches a plugin on for the bot from its row on the bot page', function () {
    $this->actingAs(User::factory()->create());

    $bot = makeBot();
    app(PluginAssignments::class)->ensureFor($bot);
    $plugin = Plugin::query()->where('slug', 'example')->firstOrFail();

    FakeTelegram::install([FakeTelegram::ok(true)]);

    Livewire::test(PluginsRelationManager::class, [
        'ownerRecord' => $bot,
        'pageClass' => ViewBot::class,
    ])
        ->callTableAction('toggle', $plugin)
        ->assertHasNoTableActionErrors();

    $on = PluginAssignment::query()
        ->where('bot_id', $bot->id)
        ->where('plugin_id', $plugin->id)
        ->firstOrFail()
        ->enabled;

    expect($on)->toBeTrue();
});
