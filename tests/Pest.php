<?php

use App\Enums\BotStatus;
use App\Models\Bot;
use App\Models\Plugin;
use App\Models\PluginAssignment;
use App\Plugins\PackageException;
use App\Plugins\PluginInstaller;
use App\Plugins\PluginRegistry;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Tests\Support\FakeTelegram;
use Tests\Support\PackageZip;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind different classes or traits.
|
*/

// Feature tests run against the PostgreSQL "testing" database, reset before every test (D-004).
pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

/**
 * A stored bot with valid, made-up credentials. Nothing here talks to Telegram.
 *
 * @param  array<string, mixed>  $attributes
 */
function makeBot(array $attributes = []): Bot
{
    $telegramId = random_int(1_000_000, 9_999_999_999);

    return Bot::query()->create(array_merge([
        'telegram_id' => $telegramId,
        'username' => 'harbot_test_'.strtolower(Str::random(8)),
        'name' => 'Test bot',
        'token' => $telegramId.':'.Str::random(35),
        'webhook_secret' => Str::random(48),
        'status' => BotStatus::Active,
        'time_zone' => 'Asia/Bahrain',
    ], $attributes));
}

/**
 * Points the plugin folder at a fresh copy of the given plugins. Each slug comes from examples/plugins,
 * or else from tests/Fixtures/plugins. Returns the new plugin folder.
 *
 * @param  list<string>  $slugs
 */
function usePlugins(array $slugs): string
{
    $root = storage_path('framework/testing/plugins-'.Str::lower(Str::random(10)));

    foreach ($slugs as $slug) {
        $source = is_dir(base_path('examples/plugins/'.$slug))
            ? base_path('examples/plugins/'.$slug)
            : base_path('tests/Fixtures/plugins/'.$slug);

        File::copyDirectory($source, $root.DIRECTORY_SEPARATOR.$slug);
    }

    config(['plugins.path' => $root]);

    $registry = app(PluginRegistry::class);
    $registry->forget();
    $registry->registerAutoloaders();

    return $root;
}

/**
 * Turns a plugin on for a bot, as the panel will do in phase 5.
 */
function enablePlugin(Bot $bot, string $slug, bool $freeText = false, int $priority = 100): void
{
    app(PluginRegistry::class)->sync();

    $plugin = Plugin::query()->where('slug', $slug)->firstOrFail();

    PluginAssignment::query()->updateOrCreate(
        ['bot_id' => $bot->id, 'plugin_id' => $plugin->id],
        ['enabled' => true, 'free_text' => $freeText, 'free_text_priority' => $priority],
    );
}

/**
 * A package for a plugin from examples/plugins or tests/Fixtures/plugins.
 *
 * @param  array<string, mixed>  $manifestChanges
 * @param  array<string, string>  $extraFiles
 */
function installerPackage(string $slug, array $manifestChanges = [], array $extraFiles = []): string
{
    $folder = is_dir(base_path('examples/plugins/'.$slug))
        ? base_path('examples/plugins/'.$slug)
        : base_path('tests/Fixtures/plugins/'.$slug);

    return PackageZip::fromFolder($folder, '', $manifestChanges, $extraFiles);
}

/**
 * Installs and returns the plugin. A failure is returned as its error key, or null.
 */
function installOutcome(string $zip, bool $update = false): ?string
{
    try {
        $installer = app(PluginInstaller::class);

        if ($update) {
            $installer->update($zip);
        } else {
            $installer->install($zip);
        }
    } catch (PackageException $e) {
        return $e->key;
    }

    return null;
}

/**
 * The answer Telegram gives to a sendMessage to the owner's private chat.
 */
function alertsSent(int $owner, int $messageId): Response
{
    return FakeTelegram::ok([
        'message_id' => $messageId,
        'date' => 1765000000,
        'chat' => ['id' => $owner, 'type' => 'private', 'first_name' => 'Owner'],
        'text' => 'ok',
    ]);
}
