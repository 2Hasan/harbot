<?php

use App\Enums\BotStatus;
use App\Models\Bot;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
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
