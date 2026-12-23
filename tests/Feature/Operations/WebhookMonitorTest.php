<?php

use App\Operations\OperatorSettings;
use Illuminate\Support\Facades\Artisan;
use Tests\Support\FakeTelegram;

/**
 * Telegram's webhook status for a bot, with its waiting updates and an optional error.
 *
 * @return array<string, mixed>
 */
function webhookStatus(int $pending, ?string $error = null): array
{
    $status = [
        'url' => 'https://example.test/telegram/webhook',
        'has_custom_certificate' => false,
        'pending_update_count' => $pending,
        'max_connections' => 40,
        'allowed_updates' => [],
    ];

    if ($error !== null) {
        $status['last_error_date'] = 1765000000;
        $status['last_error_message'] = $error;
    }

    return $status;
}

it('alerts the owner when Telegram reports a webhook error', function () {
    $owner = 881001;
    $bot = makeBot();
    app(OperatorSettings::class)->setAlertsBotId($bot->id);
    app(OperatorSettings::class)->setOwnerTelegramId($owner);

    $fake = FakeTelegram::install([
        FakeTelegram::ok(webhookStatus(0, 'Wrong response from the webhook: 500 Internal Server Error')),
        alertsSent($owner, 1),
    ]);

    expect(Artisan::call('bot:check-webhooks'))->toBe(0)
        ->and($fake->sentTexts())->toHaveCount(1)
        ->and($fake->sentTexts()[0])->toContain('Wrong response from the webhook');
});

it('does not alert about the same error twice', function () {
    $owner = 881002;
    $bot = makeBot();
    app(OperatorSettings::class)->setAlertsBotId($bot->id);
    app(OperatorSettings::class)->setOwnerTelegramId($owner);

    $fake = FakeTelegram::install([
        FakeTelegram::ok(webhookStatus(0, 'Wrong response from the webhook: 500')),
        alertsSent($owner, 1),
        FakeTelegram::ok(webhookStatus(0, 'Wrong response from the webhook: 500')),
    ]);

    Artisan::call('bot:check-webhooks');
    Artisan::call('bot:check-webhooks');

    expect($fake->sentTexts())->toHaveCount(1);
});

it('alerts when the waiting updates pass the threshold and grow', function () {
    $owner = 881003;
    $bot = makeBot();
    app(OperatorSettings::class)->setAlertsBotId($bot->id);
    app(OperatorSettings::class)->setOwnerTelegramId($owner);

    $fake = FakeTelegram::install([
        FakeTelegram::ok(webhookStatus(150)),
        alertsSent($owner, 1),
    ]);

    Artisan::call('bot:check-webhooks');

    expect($fake->sentTexts())->toHaveCount(1)
        ->and($fake->sentTexts()[0])->toContain('150');
});

it('stays quiet while the waiting updates are below the threshold', function () {
    $owner = 881004;
    $bot = makeBot();
    app(OperatorSettings::class)->setAlertsBotId($bot->id);
    app(OperatorSettings::class)->setOwnerTelegramId($owner);

    $fake = FakeTelegram::install([FakeTelegram::ok(webhookStatus(5))]);

    Artisan::call('bot:check-webhooks');

    expect($fake->sentTexts())->toBe([]);
});

it('tells the owner once when Telegram stops accepting a bot token', function () {
    $owner = 881009;
    $alerts = makeBot();
    $revoked = makeBot();
    app(OperatorSettings::class)->setAlertsBotId($alerts->id);
    app(OperatorSettings::class)->setOwnerTelegramId($owner);

    $fake = FakeTelegram::install([
        FakeTelegram::ok(webhookStatus(0)),
        FakeTelegram::error(401, 'Unauthorized'),
        alertsSent($owner, 1),
        FakeTelegram::ok(webhookStatus(0)),
        FakeTelegram::error(401, 'Unauthorized'),
    ]);

    Artisan::call('bot:check-webhooks');
    Artisan::call('bot:check-webhooks');

    expect($fake->sentTexts())->toHaveCount(1)
        ->and($fake->sentTexts()[0])->toContain('BotFather')
        ->and($revoked->refresh()->webhook_last_error)->toBe(__('telegram.errors.invalid_token'))
        ->and($revoked->webhook_checked_at)->not->toBeNull()
        ->and($alerts->refresh()->webhook_last_error)->toBeNull();
});
