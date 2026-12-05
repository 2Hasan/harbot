<?php

use App\Enums\AlertType;
use App\Enums\BotStatus;
use App\Models\Bot;
use App\Operations\Alerts;
use App\Operations\OperatorSettings;
use GuzzleHttp\Psr7\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Laravel\Horizon\Events\LongWaitDetected;
use Tests\Support\FakeTelegram;

/**
 * The owner's Telegram id is set, and a bot is chosen to send alerts. Returns that bot.
 */
function alertsConfigure(int $owner, ?BotStatus $status = null): Bot
{
    $bot = makeBot($status !== null ? ['status' => $status] : []);

    app(OperatorSettings::class)->setAlertsBotId($bot->id);
    app(OperatorSettings::class)->setOwnerTelegramId($owner);

    return $bot;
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

it('sends an alert to the owner through the alerts bot', function () {
    $owner = 880001;
    alertsConfigure($owner);
    $fake = FakeTelegram::install([alertsSent($owner, 1)]);

    expect(app(Alerts::class)->send(AlertType::Backup, 'النسخة الاحتياطية فشلت'))->toBeTrue()
        ->and($fake->sentTexts())->toBe(['النسخة الاحتياطية فشلت'])
        ->and($fake->bodiesOf('sendMessage')[0])->toContain('"chat_id":'.$owner);
});

it('does not send an alert whose kind is switched off', function () {
    $owner = 880002;
    alertsConfigure($owner);
    app(OperatorSettings::class)->setAlertTypes(['backup' => false]);
    $fake = FakeTelegram::install([]);

    expect(app(Alerts::class)->send(AlertType::Backup, 'لن يصل'))->toBeFalse()
        ->and($fake->methods())->toBe([]);
});

it('writes the alert to the log when the alerts bot is paused', function () {
    $owner = 880003;
    alertsConfigure($owner, BotStatus::Paused);
    Log::shouldReceive('warning')
        ->once()
        ->withArgs(fn (string $message, array $context): bool => str_contains($message, 'written to the log')
            && ($context['alert'] ?? null) === 'تنبيه على السجل');
    $fake = FakeTelegram::install([]);

    expect(app(Alerts::class)->send(AlertType::Webhook, 'تنبيه على السجل'))->toBeFalse()
        ->and($fake->methods())->toBe([]);
});

it('sends nothing when no owner is set, and does not fail', function () {
    $bot = makeBot();
    app(OperatorSettings::class)->setAlertsBotId($bot->id);
    $fake = FakeTelegram::install([]);

    expect(app(Alerts::class)->send(AlertType::Backup, 'بلا مالك'))->toBeFalse()
        ->and($fake->methods())->toBe([]);
});

it('groups repeated failures: one alert per window, carrying how many happened', function () {
    $owner = 880004;
    alertsConfigure($owner);
    $fake = FakeTelegram::install([alertsSent($owner, 1), alertsSent($owner, 2)]);
    $alerts = app(Alerts::class);

    $text = fn (int $count): string => 'فشلت '.$count.' مرة';

    $alerts->grouped(AlertType::PluginFailure, 'example', $text);
    $alerts->grouped(AlertType::PluginFailure, 'example', $text);
    $alerts->grouped(AlertType::PluginFailure, 'example', $text);

    // The window ends, and the next failure reports the two that were counted inside it, plus itself.
    Cache::forget('alerts:sent:plugin_failure:example');
    $alerts->grouped(AlertType::PluginFailure, 'example', $text);

    expect($fake->sentTexts())->toBe(['فشلت 1 مرة', 'فشلت 3 مرة']);
});

it('alerts when a job waits too long on a queue', function () {
    $owner = 880005;
    alertsConfigure($owner);
    $fake = FakeTelegram::install([alertsSent($owner, 1)]);

    Event::dispatch(new LongWaitDetected('redis', 'updates', 45));

    expect($fake->sentTexts())->toHaveCount(1)
        ->and($fake->sentTexts()[0])->toContain('updates');
});

it('sends a test alert even when every kind is switched off', function () {
    $owner = 880006;
    alertsConfigure($owner);
    app(OperatorSettings::class)->setAlertTypes(array_fill_keys(array_column(AlertType::cases(), 'value'), false));
    $fake = FakeTelegram::install([alertsSent($owner, 1)]);

    expect(app(Alerts::class)->test())->toBeTrue()
        ->and($fake->sentTexts())->toBe([__('operations.alerts.test')]);
});

it('tells the owner when a plugin is installed', function () {
    config(['plugins.restart_workers' => false]);
    usePlugins([]);
    $owner = 880007;
    alertsConfigure($owner);
    $fake = FakeTelegram::install([alertsSent($owner, 1)]);

    expect(installOutcome(installerPackage('example')))->toBeNull()
        ->and($fake->sentTexts())->toHaveCount(1)
        ->and($fake->sentTexts()[0])->toContain('تم تثبيت الإضافة');
});
