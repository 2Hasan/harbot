<?php

use App\Filament\Resources\Bots\Pages\ViewBot;
use App\Filament\Resources\Bots\RelationManagers\PluginsRelationManager;
use App\Filament\Resources\Plugins\Pages\ViewPlugin;
use App\Models\AuditLog;
use App\Models\Plugin;
use App\Models\PluginAssignment;
use App\Models\User;
use App\Plugins\PackageException;
use App\Plugins\PluginAssignments;
use App\Plugins\PluginRegistry;
use App\Plugins\PluginSettings;
use App\Plugins\SettingField;
use App\Plugins\SettingsRejected;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use Livewire\Livewire;
use Tests\Support\FakeTelegram;

beforeEach(function () {
    config(['plugins.restart_workers' => false]);
    usePlugins(['example', 'sharedkey']);
    app(PluginRegistry::class)->sync();
});

function sharedPlugin(): Plugin
{
    return Plugin::query()->where('slug', 'sharedkey')->firstOrFail();
}

/**
 * The key the plugin gets back through the API it uses, for one bot.
 */
function sharedSetting(string $key, mixed $default = null): mixed
{
    return app(PluginSettings::class)->value(makeBot(), 'sharedkey', $key, $default);
}

it('reads a field in the panel language, then English', function () {
    $field = SettingField::fromArray(['key' => 'api_key', 'label' => ['en' => 'API key', 'ar' => 'مفتاح الخدمة']]);
    $french = SettingField::fromArray(['key' => 'name', 'label' => ['fr' => 'Nom']]);

    app()->setLocale('en');
    $english = $field->label();
    app()->setLocale('ar');

    expect($english)->toBe('API key')
        ->and($field->label())->toBe('مفتاح الخدمة')
        ->and($french->label())->toBe('Nom')
        ->and($field->scope)->toBe(SettingField::SCOPE_BOT);
});

it('refuses a settings declaration that the panel could not show', function (array $field, string $reason) {
    expect(fn () => SettingField::listFrom([$field], strict: true))->toThrow(InvalidArgumentException::class, $reason)
        ->and(SettingField::listFrom([$field]))->toBe([]);
})->with([
    'an unknown type' => [['key' => 'colour', 'type' => 'color', 'label' => 'x'], 'unknown type'],
    'a bad key' => [['key' => 'Api-Key', 'label' => 'x'], 'lowercase'],
    'no label' => [['key' => 'name'], 'needs a label'],
    'a select without options' => [['key' => 'region', 'type' => 'select', 'label' => 'x'], 'without options'],
    'a secret switch' => [['key' => 'on', 'type' => 'bool', 'secret' => true, 'label' => 'x'], 'only a text field'],
    'an unknown scope' => [['key' => 'name', 'scope' => 'global', 'label' => 'x'], 'scope'],
]);

it('refuses two fields with the same key', function () {
    $fields = [['key' => 'name', 'label' => 'a'], ['key' => 'name', 'label' => 'b']];

    expect(fn () => SettingField::listFrom($fields, strict: true))->toThrow(InvalidArgumentException::class, 'repeats');
});

it('refuses to install a plugin whose settings are not valid', function () {
    $root = usePlugins(['badsettings']);

    expect(Artisan::call('plugin:verify', ['path' => $root.'/badsettings']))->toBe(1);
});

it('keeps a shared secret encrypted, and gives it to every bot decrypted', function () {
    app(PluginSettings::class)->saveForPlugin(sharedPlugin(), ['api_key' => '  sk-live-123  ', 'region' => 'us']);

    $raw = (string) json_encode(sharedPlugin()->settings);

    expect($raw)->not->toContain('sk-live-123')
        ->and(sharedSetting('api_key'))->toBe('sk-live-123')
        ->and(sharedSetting('region'))->toBe('us');
});

it('reads a saved value, then the given default, then the field default', function () {
    expect(sharedSetting('note'))->toBe('بدون ملاحظة')
        ->and(sharedSetting('note', 'من الاستدعاء'))->toBe('من الاستدعاء')
        ->and(sharedSetting('region'))->toBe('eu')
        ->and(sharedSetting('unknown'))->toBeNull();
});

it('drops a choice that is not in the list', function () {
    app(PluginSettings::class)->saveForPlugin(sharedPlugin(), ['api_key' => 'k', 'region' => 'mars']);

    expect(sharedPlugin()->settings)->toMatchArray(['region' => null]);
});

it('keeps a bot off until the shared key is filled, and says where to fill it', function () {
    $bot = makeBot();
    app(PluginAssignments::class)->ensureFor($bot);

    $error = null;

    try {
        app(PluginAssignments::class)->enable($bot, sharedPlugin());
    } catch (PackageException $e) {
        $error = $e->key;
    }

    app(PluginSettings::class)->saveForPlugin(sharedPlugin(), ['api_key' => 'sk-1']);
    FakeTelegram::install([FakeTelegram::ok(true)]);
    app(PluginAssignments::class)->enable($bot, sharedPlugin());

    expect($error)->toBe('needs_shared_setup')
        ->and(PluginAssignment::query()->where('bot_id', $bot->id)->where('plugin_id', sharedPlugin()->id)->value('enabled'))->toBeTrue();
});

it('saves nothing when the plugin refuses the key', function () {
    expect(fn () => app(PluginSettings::class)->saveForPlugin(sharedPlugin(), ['api_key' => 'refused']))
        ->toThrow(SettingsRejected::class, 'مفتاح الخدمة: رفضت الخدمة هذا المفتاح.');

    expect(sharedPlugin()->settings)->toBeNull();
});

it('refuses the settings when the check fails, and keeps the key out of the log', function () {
    $log = Log::spy();

    expect(fn () => app(PluginSettings::class)->saveForPlugin(sharedPlugin(), ['api_key' => 'explode']))
        ->toThrow(SettingsRejected::class);

    $log->shouldHaveReceived('warning')->withArgs(fn (string $message): bool => str_contains($message, 'refused the key ***')
        && ! str_contains($message, 'explode'));
    expect(sharedPlugin()->settings)->toBeNull();
});

it('keeps a saved secret when the field is left empty', function () {
    $settings = app(PluginSettings::class);
    $settings->saveForPlugin(sharedPlugin(), ['api_key' => 'sk-first']);
    $settings->saveForPlugin(sharedPlugin(), ['api_key' => '', 'region' => 'us']);

    expect(sharedSetting('api_key'))->toBe('sk-first');
});

it('records which settings changed, never their values', function () {
    app(PluginSettings::class)->saveForPlugin(sharedPlugin(), ['api_key' => 'sk-secret-value']);

    $entry = AuditLog::query()->where('action', 'plugin.settings_saved')->latest('id')->firstOrFail();

    expect(json_encode($entry->changes))->not->toContain('sk-secret-value')
        ->and($entry->changes['keys'] ?? [])->toContain('api_key');
});

it('saves the shared settings from the plugin page', function () {
    $this->actingAs(User::factory()->create());

    Livewire::test(ViewPlugin::class, ['record' => sharedPlugin()->getKey()])
        ->assertSee('يحتاج إلى إعداد')
        ->callAction('shared_settings', data: ['api_key' => 'sk-from-panel', 'region' => 'eu'])
        ->assertHasNoActionErrors()
        ->assertSee('جاهزة');

    expect(sharedSetting('api_key'))->toBe('sk-from-panel');
});

it('keeps the form open when the plugin refuses the key', function () {
    $this->actingAs(User::factory()->create());

    Livewire::test(ViewPlugin::class, ['record' => sharedPlugin()->getKey()])
        ->callAction('shared_settings', data: ['api_key' => 'refused'])
        ->assertActionMounted('shared_settings')
        ->assertNotified(__('plugins.errors.settings_rejected'));

    expect(sharedPlugin()->settings)->toBeNull();
});

it('shows only the bot fields on the bot page', function () {
    $this->actingAs(User::factory()->create());

    $bot = makeBot();
    app(PluginAssignments::class)->ensureFor($bot);

    Livewire::test(PluginsRelationManager::class, ['ownerRecord' => $bot, 'pageClass' => ViewBot::class])
        ->mountTableAction('settings', sharedPlugin())
        ->assertTableActionDataSet(['note' => 'بدون ملاحظة'])
        ->assertDontSee('مفتاح الخدمة');

    Livewire::test(PluginsRelationManager::class, ['ownerRecord' => $bot, 'pageClass' => ViewBot::class])
        ->callTableAction('settings', sharedPlugin(), data: ['note' => 'ملاحظة البوت'])
        ->assertHasNoTableActionErrors();

    expect(app(PluginSettings::class)->value($bot, 'sharedkey', 'note'))->toBe('ملاحظة البوت')
        ->and(PluginAssignment::query()->where('bot_id', $bot->id)->where('plugin_id', sharedPlugin()->id)->first()?->settings)
        ->not->toHaveKey('api_key');
});
