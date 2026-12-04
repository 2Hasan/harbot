<?php

use App\Jobs\ProcessChatUpdates;
use App\Telegram\BotRuntime;
use App\Telegram\Updates\ChatUpdateQueue;
use Tests\Support\FakeTelegram;
use Tests\Support\Updates;

it('processes a chat\'s updates in update_id order even when they arrive out of order', function () {
    $bot = makeBot();
    $chat = random_int(100000, 999999);
    $sent = fn () => FakeTelegram::ok(['message_id' => 1, 'date' => 1765000000, 'chat' => ['id' => $chat, 'type' => 'private', 'first_name' => 'Ali']]);
    $fake = FakeTelegram::install([$sent(), $sent(), $sent()]);

    Updates::deliver($bot, [
        Updates::message(5, $chat, '/ping'),
        Updates::message(3, $chat, '/start'),
        Updates::message(4, $chat, '/help'),
    ]);

    expect($fake->sentTexts())->toBe([
        __('telegram.replies.start'),
        __('telegram.replies.help'),
        __('telegram.replies.ping'),
    ]);
});

it('drops an update that cannot be read and carries on with the rest of its chat', function () {
    $bot = makeBot();
    $chat = random_int(100000, 999999);
    $sent = fn () => FakeTelegram::ok(['message_id' => 1, 'date' => 1765000000, 'chat' => ['id' => $chat, 'type' => 'private', 'first_name' => 'Ali']]);
    $fake = FakeTelegram::install([$sent()]);

    app(ChatUpdateQueue::class)->push($bot->id, (string) $chat, 1, '{not json');

    Updates::deliver($bot, [Updates::message(2, $chat, '/ping')]);

    expect($fake->sentTexts())->toBe([__('telegram.replies.ping')])
        ->and(app(ChatUpdateQueue::class)->hasPending($bot->id, (string) $chat))->toBeFalse();
});

it('waits while another worker holds the chat lock, then processes the chat after the release', function () {
    $bot = makeBot();
    $chat = random_int(100000, 999999);
    $queue = app(ChatUpdateQueue::class);
    $sent = FakeTelegram::ok(['message_id' => 1, 'date' => 1765000000, 'chat' => ['id' => $chat, 'type' => 'private', 'first_name' => 'Ali']]);
    $fake = FakeTelegram::install([$sent]);

    $queue->push($bot->id, (string) $chat, 1, json_encode(Updates::message(1, $chat, '/ping'), JSON_THROW_ON_ERROR));

    $lock = $queue->lock($bot->id, (string) $chat);
    expect($lock->get())->toBeTrue();

    (new ProcessChatUpdates($bot->id, (string) $chat))->handle($queue, app(BotRuntime::class));

    expect($fake->sentTexts())->toBe([])
        ->and($queue->hasPending($bot->id, (string) $chat))->toBeTrue();

    $lock->release();

    (new ProcessChatUpdates($bot->id, (string) $chat))->handle($queue, app(BotRuntime::class));

    expect($fake->sentTexts())->toBe([__('telegram.replies.ping')])
        ->and($queue->hasPending($bot->id, (string) $chat))->toBeFalse();
});

it('answers /start, /help and /ping in private chats', function () {
    $bot = makeBot();
    $chat = random_int(100000, 999999);
    $sent = fn () => FakeTelegram::ok(['message_id' => 1, 'date' => 1765000000, 'chat' => ['id' => $chat, 'type' => 'private', 'first_name' => 'Ali']]);
    $fake = FakeTelegram::install([$sent(), $sent(), $sent()]);

    Updates::deliver($bot, [
        Updates::message(1, $chat, '/start'),
        Updates::message(2, $chat, '/help'),
        Updates::message(3, $chat, '/ping'),
    ]);

    expect($fake->sentTexts())->toBe([
        __('telegram.replies.start'),
        __('telegram.replies.help'),
        __('telegram.replies.ping'),
    ]);
});

it('tells a private user that a command is unknown', function () {
    $bot = makeBot();
    $chat = random_int(100000, 999999);
    $sent = FakeTelegram::ok(['message_id' => 1, 'date' => 1765000000, 'chat' => ['id' => $chat, 'type' => 'private', 'first_name' => 'Ali']]);
    $fake = FakeTelegram::install([$sent]);

    Updates::deliver($bot, [Updates::message(1, $chat, '/nothing_here')]);

    expect($fake->sentTexts())->toBe([__('telegram.replies.unknown_command')]);
});

it('stays silent about an unknown command in a group', function () {
    $bot = makeBot();
    $chat = random_int(100000, 999999);
    $fake = FakeTelegram::install([]);

    Updates::deliver($bot, [Updates::message(1, $chat, '/nothing_here', 'supergroup')]);

    expect($fake->methods())->toBe([]);
});

it('does not dispatch edited messages to the built-in handlers', function () {
    $bot = makeBot();
    $chat = random_int(100000, 999999);
    $fake = FakeTelegram::install([]);

    Updates::deliver($bot, [Updates::edited(1, $chat, '/ping')]);

    expect($fake->methods())->toBe([]);
});

it('answers a button press that no handler claims, so the button stops spinning', function () {
    $bot = makeBot();
    $chat = random_int(100000, 999999);
    $fake = FakeTelegram::install([FakeTelegram::ok(true)]);

    Updates::deliver($bot, [Updates::callback(1, $chat, 'old-button')]);

    expect($fake->methods())->toBe(['answerCallbackQuery'])
        ->and($fake->bodiesOf('answerCallbackQuery')[0])->toContain(__('telegram.replies.callback_unhandled'));
});
