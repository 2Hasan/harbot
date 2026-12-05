<?php

use App\Models\Bot;
use App\Models\Plugin;
use App\Models\PluginAssignment;
use App\Plugins\PackageException;
use App\Plugins\PluginAssignments;
use App\Plugins\PluginRegistry;
use Tests\Support\FakeTelegram;
use Tests\Support\Updates;

/**
 * Whether the plugin is switched on for the bot.
 */
function assignmentIsOn(Bot $bot, string $slug): bool
{
    $plugin = Plugin::query()->where('slug', $slug)->firstOrFail();

    return (bool) PluginAssignment::query()
        ->where('bot_id', $bot->id)
        ->where('plugin_id', $plugin->id)
        ->first()?->enabled;
}

function assignmentPlugin(string $slug): Plugin
{
    return Plugin::query()->where('slug', $slug)->firstOrFail();
}

/**
 * Writes a plugin with many commands into the plugin folder, for the command-limit rule.
 */
function writeBigPlugin(string $root, int $commands): void
{
    $directory = $root.DIRECTORY_SEPARATOR.'bigcmds';
    mkdir($directory.DIRECTORY_SEPARATOR.'src', 0777, true);

    $names = array_map(fn (int $i): string => 'c'.$i, range(1, $commands));
    $declared = array_combine($names, array_fill(0, $commands, 'أمر'));

    file_put_contents($directory.DIRECTORY_SEPARATOR.'plugin.json', json_encode([
        'name' => 'أوامر كثيرة',
        'slug' => 'bigcmds',
        'description' => 'إضافة لها أوامر كثيرة',
        'version' => '1.0.0',
        'requires' => '^1.0',
        'namespace' => 'Plugins\\Bigcmds\\',
        'main' => 'BigcmdsPlugin',
        'commands' => $declared,
    ], JSON_THROW_ON_ERROR));

    file_put_contents($directory.DIRECTORY_SEPARATOR.'src'.DIRECTORY_SEPARATOR.'BigcmdsPlugin.php', sprintf(<<<'PHP'
<?php

namespace Plugins\Bigcmds;

use App\Plugins\Contracts\BotPlugin;
use App\Plugins\PluginContext;
use SergiX44\Nutgram\Nutgram;

final class BigcmdsPlugin implements BotPlugin
{
    public function commands(): array
    {
        return array_combine(array_map(fn (int $i): string => 'c'.$i, range(1, %d)), array_fill(0, %d, 'أمر'));
    }

    public function register(Nutgram $bot, PluginContext $context): void {}
}

PHP, $commands, $commands));
}

beforeEach(function () {
    config(['plugins.restart_workers' => false]);
    usePlugins(['settingsplug', 'example', 'startpl']);
    app(PluginRegistry::class)->sync();
});

it('gives a bot a row for every installed plugin, and leaves them off', function () {
    $bot = makeBot();

    app(PluginAssignments::class)->ensureFor($bot);

    expect(PluginAssignment::query()->where('bot_id', $bot->id)->count())->toBe(3)
        ->and(assignmentIsOn($bot, 'example'))->toBeFalse()
        ->and(assignmentIsOn($bot, 'settingsplug'))->toBeFalse();
});

it('refuses to enable a plugin while a required setting is empty', function () {
    $bot = makeBot();
    app(PluginAssignments::class)->ensureFor($bot);

    $error = null;

    try {
        app(PluginAssignments::class)->enable($bot, assignmentPlugin('settingsplug'));
    } catch (PackageException $e) {
        $error = $e->key;
    }

    expect($error)->toBe('needs_setup')
        ->and(assignmentIsOn($bot, 'settingsplug'))->toBeFalse();
});

it('stores a secret encrypted, and reads it back decrypted', function () {
    $bot = makeBot();
    app(PluginAssignments::class)->ensureFor($bot);

    app(PluginAssignments::class)->saveSettings($bot, assignmentPlugin('settingsplug'), [
        'api_key' => 'secret-value-123',
        'greeting' => 'مرحبا',
    ]);

    // The settings as they are stored in the database, encrypted where they are secrets.
    $raw = json_encode(PluginAssignment::query()
        ->where('bot_id', $bot->id)
        ->where('plugin_id', assignmentPlugin('settingsplug')->id)
        ->firstOrFail()
        ->settings, JSON_THROW_ON_ERROR);

    expect($raw)->not->toContain('secret-value-123')
        ->and(app(PluginAssignments::class)->setting($bot, 'settingsplug', 'api_key'))->toBe('secret-value-123')
        ->and(app(PluginAssignments::class)->setting($bot, 'settingsplug', 'greeting'))->toBe('مرحبا');
});

it('keeps a stored secret when the form is saved with it left empty', function () {
    $bot = makeBot();
    app(PluginAssignments::class)->ensureFor($bot);
    $plugin = assignmentPlugin('settingsplug');

    app(PluginAssignments::class)->saveSettings($bot, $plugin, ['api_key' => 'first-secret']);
    app(PluginAssignments::class)->saveSettings($bot, $plugin, ['api_key' => '', 'greeting' => 'أهلاً بك']);

    expect(app(PluginAssignments::class)->setting($bot, 'settingsplug', 'api_key'))->toBe('first-secret');
});

it('enables a plugin once its required setting is filled, and sets the bot command menu', function () {
    $bot = makeBot();
    app(PluginAssignments::class)->ensureFor($bot);
    $plugin = assignmentPlugin('settingsplug');

    app(PluginAssignments::class)->saveSettings($bot, $plugin, ['api_key' => 'k-1']);

    $fake = FakeTelegram::install([FakeTelegram::ok(true)]);

    app(PluginAssignments::class)->enable($bot, $plugin);

    $body = json_decode($fake->bodiesOf('setMyCommands')[0], true, flags: JSON_THROW_ON_ERROR);
    $list = is_array($body) && is_string($body['commands'] ?? null)
        ? json_decode($body['commands'], true, flags: JSON_THROW_ON_ERROR)
        : [];

    expect(assignmentIsOn($bot, 'settingsplug'))->toBeTrue()
        ->and(collect(is_array($list) ? $list : [])->pluck('command')->all())->toContain('greet');
});

it('answers an enabled plugin command with the greeting set for that bot', function () {
    $bot = makeBot();
    app(PluginAssignments::class)->ensureFor($bot);
    $plugin = assignmentPlugin('settingsplug');
    app(PluginAssignments::class)->saveSettings($bot, $plugin, ['api_key' => 'k-1', 'greeting' => 'مرحباً بك']);
    app(PluginAssignments::class)->enable($bot, $plugin);

    $chat = random_int(100000, 999999);
    $fake = FakeTelegram::install([FakeTelegram::ok(['message_id' => 1, 'date' => 1765000000, 'chat' => ['id' => $chat, 'type' => 'private', 'first_name' => 'Ali']])]);

    Updates::deliver($bot, [Updates::message(1, $chat, '/greet')]);

    expect($fake->sentTexts())->toBe(['مرحباً بك']);
});

it('refuses to enable a plugin that would push the bot past the command limit', function () {
    writeBigPlugin(config()->string('plugins.path'), 99);
    app(PluginRegistry::class)->forget();
    app(PluginRegistry::class)->sync();

    $bot = makeBot();
    app(PluginAssignments::class)->ensureFor($bot);

    $error = null;

    try {
        app(PluginAssignments::class)->enable($bot, assignmentPlugin('bigcmds'));
    } catch (PackageException $e) {
        $error = $e->key;
    }

    expect($error)->toBe('command_limit');
});

it('refuses free text for a plugin that does not take it', function () {
    $bot = makeBot();
    app(PluginAssignments::class)->ensureFor($bot);

    $error = null;

    try {
        app(PluginAssignments::class)->setFreeText($bot, assignmentPlugin('startpl'), true, 10);
    } catch (PackageException $e) {
        $error = $e->key;
    }

    expect($error)->toBe('no_free_text');
});

it('stores free text with its priority, kept within the allowed range', function () {
    $bot = makeBot();
    app(PluginAssignments::class)->ensureFor($bot);

    app(PluginAssignments::class)->setFreeText($bot, assignmentPlugin('example'), true, 5000);

    $assignment = PluginAssignment::query()
        ->where('bot_id', $bot->id)
        ->where('plugin_id', assignmentPlugin('example')->id)
        ->firstOrFail();

    expect($assignment->free_text)->toBeTrue()
        ->and($assignment->free_text_priority)->toBe(999);
});

it('enables a plugin on every existing bot where it can be enabled, and counts the rest', function () {
    $first = makeBot();
    $second = makeBot();
    $third = makeBot();
    app(PluginAssignments::class)->ensureForPlugin(assignmentPlugin('example'));
    app(PluginAssignments::class)->ensureForPlugin(assignmentPlugin('settingsplug'));

    FakeTelegram::install([FakeTelegram::ok(true), FakeTelegram::ok(true), FakeTelegram::ok(true)]);

    $result = app(PluginAssignments::class)->enableForAll(assignmentPlugin('example'));

    expect($result)->toBe(['enabled' => 3, 'skipped' => 0])
        ->and(assignmentIsOn($first, 'example'))->toBeTrue()
        ->and(assignmentIsOn($second, 'example'))->toBeTrue()
        ->and(assignmentIsOn($third, 'example'))->toBeTrue();
});
