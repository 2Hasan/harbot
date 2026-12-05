<?php

use App\Jobs\ProcessChatUpdates;
use App\Telegram\BotRuntime;
use App\Telegram\Updates\ChatUpdateQueue;
use Tests\Support\FakeTelegram;
use Tests\Support\Updates;

/**
 * A sendMessage answer, as Telegram sends it back.
 *
 * @return array<string, mixed>
 */
function orderingSentAnswer(int $chat): array
{
    return ['message_id' => 1, 'date' => 1765000000, 'chat' => ['id' => $chat, 'type' => 'private', 'first_name' => 'Ali']];
}

it('processes a chat\'s updates in update_id order even when they arrive out of order', function () {
    $bot = makeBot();
    $chat = random_int(100000, 999999);
    $fake = FakeTelegram::install([
        FakeTelegram::ok(orderingSentAnswer($chat)),
        FakeTelegram::ok(orderingSentAnswer($chat)),
        FakeTelegram::ok(orderingSentAnswer($chat)),
    ]);

    Updates::deliver($bot, [
        Updates::message(5, $chat, '/start'),
        Updates::message(3, $chat, '/nothing_here'),
        Updates::message(4, $chat, '/help'),
    ]);

    $texts = $fake->sentTexts();

    expect($texts)->toHaveCount(3)
        ->and($texts[0])->toBe(__('telegram.replies.unknown_command'))
        ->and($texts[1])->toStartWith('الأوامر المتاحة:')
        ->and($texts[2])->toBe(__('telegram.replies.start'));
});

it('drops an update that cannot be read and carries on with the rest of its chat', function () {
    $bot = makeBot();
    $chat = random_int(100000, 999999);
    $fake = FakeTelegram::install([FakeTelegram::ok(orderingSentAnswer($chat))]);

    app(ChatUpdateQueue::class)->push($bot->id, (string) $chat, 1, '{not json');

    Updates::deliver($bot, [Updates::message(2, $chat, '/start')]);

    expect($fake->sentTexts())->toBe([__('telegram.replies.start')])
        ->and(app(ChatUpdateQueue::class)->hasPending($bot->id, (string) $chat))->toBeFalse();
});

it('waits while another worker holds the chat lock, then processes the chat after the release', function () {
    $bot = makeBot();
    $chat = random_int(100000, 999999);
    $queue = app(ChatUpdateQueue::class);
    $fake = FakeTelegram::install([FakeTelegram::ok(orderingSentAnswer($chat))]);

    $queue->push($bot->id, (string) $chat, 1, json_encode(Updates::message(1, $chat, '/start'), JSON_THROW_ON_ERROR));

    $lock = $queue->lock($bot->id, (string) $chat);
    expect($lock->get())->toBeTrue();

    (new ProcessChatUpdates($bot->id, (string) $chat))->handle($queue, app(BotRuntime::class));

    expect($fake->sentTexts())->toBe([])
        ->and($queue->hasPending($bot->id, (string) $chat))->toBeTrue();

    $lock->release();

    (new ProcessChatUpdates($bot->id, (string) $chat))->handle($queue, app(BotRuntime::class));

    expect($fake->sentTexts())->toBe([__('telegram.replies.start')])
        ->and($queue->hasPending($bot->id, (string) $chat))->toBeFalse();
});

it('answers /start and /help in private chats', function () {
    $bot = makeBot();
    $chat = random_int(100000, 999999);
    $fake = FakeTelegram::install([
        FakeTelegram::ok(orderingSentAnswer($chat)),
        FakeTelegram::ok(orderingSentAnswer($chat)),
    ]);

    Updates::deliver($bot, [
        Updates::message(1, $chat, '/start'),
        Updates::message(2, $chat, '/help'),
    ]);

    expect($fake->sentTexts())->toHaveCount(2)
        ->and($fake->sentTexts()[0])->toBe(__('telegram.replies.start'))
        ->and($fake->sentTexts()[1])->toStartWith('الأوامر المتاحة:');
});

it('tells a private user that a command is unknown', function () {
    $bot = makeBot();
    $chat = random_int(100000, 999999);
    $fake = FakeTelegram::install([FakeTelegram::ok(orderingSentAnswer($chat))]);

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

    Updates::deliver($bot, [Updates::edited(1, $chat, '/start')]);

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
