<?php

use App\Bots\BotException;
use App\Bots\BotManager;
use App\Enums\BotStatus;
use App\Models\Bot;
use App\Telegram\TelegramApiException;
use Tests\Support\FakeTelegram;

it('activates a bot by setting its commands and then its webhook, with the secret and allowed updates', function () {
    $bot = makeBot(['status' => BotStatus::Paused]);
    $fake = FakeTelegram::install([FakeTelegram::ok(true), FakeTelegram::ok(true)]);

    app(BotManager::class)->activate($bot);

    expect($fake->methods())->toBe(['setMyCommands', 'setWebhook'])
        ->and($bot->refresh()->status)->toBe(BotStatus::Active);

    $webhook = $fake->bodiesOf('setWebhook')[0];

    expect($webhook)
        ->toContain($bot->webhookUrl())
        ->toContain($bot->webhook_secret)
        ->toContain('my_chat_member')
        ->toContain('callback_query');
});

it('keeps the bot paused when Telegram refuses the webhook', function () {
    $bot = makeBot(['status' => BotStatus::Paused]);
    FakeTelegram::install([
        FakeTelegram::ok(true),
        FakeTelegram::error(400, 'Bad Request: bad webhook: HTTPS URL must be provided'),
    ]);

    expect(fn () => app(BotManager::class)->activate($bot))->toThrow(TelegramApiException::class);

    expect($bot->refresh()->status)->toBe(BotStatus::Paused);
});

it('removes the webhook when pausing, and drops pending updates only when asked', function () {
    $bot = makeBot();
    $fake = FakeTelegram::install([FakeTelegram::ok(true)]);

    app(BotManager::class)->pause($bot, true);

    $body = json_decode($fake->bodiesOf('deleteWebhook')[0], true, flags: JSON_THROW_ON_ERROR);

    expect($fake->methods())->toBe(['deleteWebhook'])
        ->and(is_array($body) && ($body['drop_pending_updates'] ?? false) === true)->toBeTrue()
        ->and($bot->refresh()->status)->toBe(BotStatus::Paused);
});

it('soft-deletes a bot even when Telegram cannot remove its webhook', function () {
    $bot = makeBot();
    FakeTelegram::install([FakeTelegram::error(401, 'Unauthorized')]);

    $removed = app(BotManager::class)->delete($bot);

    $trashed = Bot::withTrashed()->findOrFail($bot->id);

    expect($removed)->toBeFalse()
        ->and(Bot::query()->find($bot->id))->toBeNull()
        ->and($trashed->trashed())->toBeTrue()
        ->and($trashed->isActive())->toBeFalse();
});

it('permanently deletes a trashed bot only after its username is typed', function () {
    $bot = makeBot(['username' => 'harbot_gone_bot']);
    $bot->delete();

    $trashed = Bot::withTrashed()->findOrFail($bot->id);

    expect(fn () => app(BotManager::class)->forceDelete($trashed, 'some_other_bot'))
        ->toThrow(BotException::class, __('bots.errors.confirmation_mismatch'));

    app(BotManager::class)->forceDelete($trashed, '@HARBOT_GONE_bot');

    expect(Bot::withTrashed()->find($bot->id))->toBeNull();
});

it('refuses to permanently delete a bot that is not in the trash', function () {
    $bot = makeBot(['username' => 'harbot_live_bot']);

    expect(fn () => app(BotManager::class)->forceDelete($bot, 'harbot_live_bot'))
        ->toThrow(BotException::class, __('bots.errors.not_trashed'));

    expect(Bot::query()->find($bot->id))->not->toBeNull();
});

it('refuses a replacement token that belongs to another bot', function () {
    $originalToken = '555001:AAHoriginalTokenValueXXXXXXXXXXXXXXX';
    $bot = makeBot(['telegram_id' => 555001, 'token' => $originalToken]);

    FakeTelegram::install([FakeTelegram::ok(FakeTelegram::botInfo(555999, 'harbot_other_bot'))]);

    expect(fn () => app(BotManager::class)->replaceToken($bot, '555999:AAHtokenValueXXXXXXXXXXXXXXXXXXXXXXXX'))
        ->toThrow(BotException::class, __('bots.errors.token_mismatch'));

    expect($bot->refresh()->token)->toBe($originalToken);
});

it('sets the webhook again with the new token when an active bot gets one', function () {
    $bot = makeBot(['telegram_id' => 555002]);
    $newToken = '555002:AAHnewTokenValueXXXXXXXXXXXXXXXXXXXXXX';

    $fake = FakeTelegram::install([
        FakeTelegram::ok(FakeTelegram::botInfo(555002, $bot->username ?? 'harbot_test_bot')),
        FakeTelegram::ok(true),
        FakeTelegram::ok(true),
    ]);

    app(BotManager::class)->replaceToken($bot, $newToken);

    expect($fake->methods())->toBe(['getMe', 'setMyCommands', 'setWebhook'])
        ->and($bot->refresh()->token)->toBe($newToken);
});

it('stores the webhook health that Telegram reports', function () {
    $bot = makeBot();

    FakeTelegram::install([FakeTelegram::ok([
        'url' => 'https://example.test/telegram/'.$bot->uuid,
        'has_custom_certificate' => false,
        'pending_update_count' => 4,
        'last_error_date' => 1765000000,
        'last_error_message' => 'Wrong response from the webhook: 500 Internal Server Error',
    ])]);

    app(BotManager::class)->checkWebhook($bot);

    $fresh = $bot->refresh();

    expect($fresh->webhook_pending_updates)->toBe(4)
        ->and($fresh->webhook_last_error)->toContain('500')
        ->and($fresh->webhook_last_error_at)->not->toBeNull()
        ->and($fresh->webhook_checked_at)->not->toBeNull();
});
