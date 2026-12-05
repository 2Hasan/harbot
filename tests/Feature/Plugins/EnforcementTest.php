<?php

use GuzzleHttp\Psr7\Response;
use Tests\Support\FakeTelegram;
use Tests\Support\Updates;

/**
 * Answers for sendMessage, which Telegram returns as a Message.
 *
 * @return list<Response>
 */
function enforcementMessages(int $count, int $chat): array
{
    $answers = [];

    for ($i = 0; $i < $count; $i++) {
        $answers[] = FakeTelegram::ok(['message_id' => $i + 1, 'date' => 1765000000, 'chat' => ['id' => $chat, 'type' => 'private', 'first_name' => 'Ali']]);
    }

    return $answers;
}

it('refuses a command the plugin did not declare, and drops the whole plugin', function () {
    $bot = makeBot();
    usePlugins(['guardbad']);
    enablePlugin($bot, 'guardbad');

    $chat = random_int(100000, 999999);
    $fake = FakeTelegram::install(enforcementMessages(2, $chat));

    Updates::deliver($bot, [Updates::message(1, $chat, '/ok')]);

    // /ok was registered before the undeclared /sneaky failed, so the rollback must remove it too.
    expect($fake->sentTexts())->toBe([__('telegram.replies.unknown_command')]);
});

it('keeps a plugin that registers only what it declared', function () {
    $bot = makeBot();
    usePlugins(['guardgood']);
    enablePlugin($bot, 'guardgood');

    $chat = random_int(100000, 999999);
    $fake = FakeTelegram::install(enforcementMessages(2, $chat));

    Updates::deliver($bot, [Updates::message(1, $chat, '/good')]);

    expect($fake->sentTexts())->toBe(['good-ok']);
});

it('refuses a catch-all callback query, so the button is answered by the system instead', function () {
    $bot = makeBot();
    usePlugins(['guardcb']);
    enablePlugin($bot, 'guardcb');

    $chat = random_int(100000, 999999);
    $fake = FakeTelegram::install([FakeTelegram::ok(true)]);

    Updates::deliver($bot, [Updates::callback(1, $chat, 'anything')]);

    expect($fake->methods())->toBe(['answerCallbackQuery'])
        ->and($fake->bodiesOf('answerCallbackQuery')[0])->toContain(__('telegram.replies.callback_unhandled'))
        ->and($fake->bodiesOf('answerCallbackQuery')[0])->not->toContain('taken');
});

it('lets a plugin with a duplicate command be dropped, while the first plugin keeps its command', function () {
    $bot = makeBot();
    usePlugins(['dupping', 'example']);
    enablePlugin($bot, 'dupping');
    enablePlugin($bot, 'example');

    $chat = random_int(100000, 999999);
    $fake = FakeTelegram::install(enforcementMessages(2, $chat));

    Updates::deliver($bot, [
        Updates::message(1, $chat, '/ping'),
        Updates::message(2, $chat, '/echo hello'),
    ]);

    // "dupping" sorts first and claims /ping. "example" fails on that duplicate and is dropped as a whole,
    // so its /echo is unknown too.
    expect($fake->sentTexts())->toBe(['dup-pong', __('telegram.replies.unknown_command')]);
});
