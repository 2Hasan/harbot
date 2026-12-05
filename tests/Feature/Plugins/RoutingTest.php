<?php

use App\Bots\BotManager;
use App\Enums\BotStatus;
use GuzzleHttp\Psr7\Response;
use Tests\Support\FakeTelegram;
use Tests\Support\Updates;

/**
 * Answers for sendMessage, which Telegram returns as a Message.
 *
 * @return list<Response>
 */
function routingMessages(int $count, int $chat): array
{
    $answers = [];

    for ($i = 0; $i < $count; $i++) {
        $answers[] = FakeTelegram::ok(['message_id' => $i + 1, 'date' => 1765000000, 'chat' => ['id' => $chat, 'type' => 'private', 'first_name' => 'Ali']]);
    }

    return $answers;
}

it('answers /ping from the example plugin when it is enabled for the bot', function () {
    $bot = makeBot();
    usePlugins(['example']);
    enablePlugin($bot, 'example');

    $chat = random_int(100000, 999999);
    $fake = FakeTelegram::install(routingMessages(1, $chat));

    Updates::deliver($bot, [Updates::message(1, $chat, '/ping')]);

    expect($fake->sentTexts())->toBe(['pong']);
});

it('does not answer /ping when the example plugin is not enabled for the bot', function () {
    $bot = makeBot();
    usePlugins(['example']);

    $chat = random_int(100000, 999999);
    $fake = FakeTelegram::install(routingMessages(1, $chat));

    Updates::deliver($bot, [Updates::message(1, $chat, '/ping')]);

    expect($fake->sentTexts())->toBe([__('telegram.replies.unknown_command')]);
});

it('echoes the text that follows /echo', function () {
    $bot = makeBot();
    usePlugins(['example']);
    enablePlugin($bot, 'example');

    $chat = random_int(100000, 999999);
    $fake = FakeTelegram::install(routingMessages(1, $chat));

    Updates::deliver($bot, [Updates::message(1, $chat, '/echo hello there')]);

    expect($fake->sentTexts())->toBe(['hello there']);
});

it('lists the enabled plugin commands in /help', function () {
    $bot = makeBot();
    usePlugins(['example']);
    enablePlugin($bot, 'example');

    $chat = random_int(100000, 999999);
    $fake = FakeTelegram::install(routingMessages(1, $chat));

    Updates::deliver($bot, [Updates::message(1, $chat, '/help')]);

    expect($fake->sentTexts()[0])
        ->toStartWith('الأوامر المتاحة:')
        ->toContain('/ping')
        ->toContain('/echo');
});

it('registers the enabled plugin commands in the bot menu when it is activated', function () {
    $bot = makeBot(['status' => BotStatus::Paused]);
    usePlugins(['example']);
    enablePlugin($bot, 'example');

    $fake = FakeTelegram::install([FakeTelegram::ok(true), FakeTelegram::ok(true)]);

    app(BotManager::class)->activate($bot);

    // Nutgram sends the command list as a JSON string inside the request body.
    $body = json_decode($fake->bodiesOf('setMyCommands')[0], true, flags: JSON_THROW_ON_ERROR);
    $list = is_array($body) && is_string($body['commands'] ?? null)
        ? json_decode($body['commands'], true, flags: JSON_THROW_ON_ERROR)
        : [];
    $names = collect(is_array($list) ? $list : [])->pluck('command')->all();

    expect($names)->toContain('start', 'help', 'ping', 'echo', 'ask', 'button');
});

it('sends the /start welcome when the payload belongs to no enabled plugin', function () {
    $bot = makeBot();
    usePlugins(['example']);

    $chat = random_int(100000, 999999);
    $fake = FakeTelegram::install(routingMessages(1, $chat));

    Updates::deliver($bot, [Updates::message(1, $chat, '/start startpl_xyz')]);

    expect($fake->sentTexts())->toBe([__('telegram.replies.start')]);
});

it('passes the payload to the plugin named before the underscore', function () {
    $bot = makeBot();
    usePlugins(['startpl']);
    enablePlugin($bot, 'startpl');

    $chat = random_int(100000, 999999);
    $fake = FakeTelegram::install(routingMessages(1, $chat));

    Updates::deliver($bot, [Updates::message(1, $chat, '/start startpl_xyz')]);

    expect($fake->sentTexts())->toBe(['got:xyz']);
});

it('treats a src_ payload as a plain welcome until start-link tracking arrives in phase 10', function () {
    $bot = makeBot();
    usePlugins(['example']);
    enablePlugin($bot, 'example');

    $chat = random_int(100000, 999999);
    $fake = FakeTelegram::install(routingMessages(1, $chat));

    Updates::deliver($bot, [Updates::message(1, $chat, '/start src_campaign')]);

    expect($fake->sentTexts())->toBe([__('telegram.replies.start')]);
});

it('offers free text to an opted-in plugin, and ignores it when the plugin is not opted in', function () {
    $bot = makeBot();
    usePlugins(['example']);
    enablePlugin($bot, 'example', freeText: true);

    $chat = random_int(100000, 999999);
    $fake = FakeTelegram::install(routingMessages(1, $chat));

    Updates::deliver($bot, [Updates::message(1, $chat, 'hi there')]);

    expect($fake->sentTexts())->toBe(['استلمت رسالتك: hi there']);

    $other = makeBot();
    enablePlugin($other, 'example', freeText: false);

    $quiet = FakeTelegram::install([]);
    Updates::deliver($other, [Updates::message(2, $chat, 'hi there')]);

    expect($quiet->methods())->toBe([]);
});

it('stops at the first free-text plugin in priority order', function () {
    $bot = makeBot();
    usePlugins(['ftfirst', 'ftsecond']);
    enablePlugin($bot, 'ftsecond', freeText: true, priority: 20);
    enablePlugin($bot, 'ftfirst', freeText: true, priority: 10);

    $chat = random_int(100000, 999999);
    $fake = FakeTelegram::install(routingMessages(2, $chat));

    Updates::deliver($bot, [Updates::message(1, $chat, 'hi')]);

    expect($fake->sentTexts())->toBe(['first:hi']);
});

it('counts a failing free-text plugin as handled, and tells a private user, without touching the others', function () {
    $bot = makeBot();
    usePlugins(['ftboom', 'ftsecond', 'example']);
    enablePlugin($bot, 'ftboom', freeText: true, priority: 10);
    enablePlugin($bot, 'ftsecond', freeText: true, priority: 20);
    enablePlugin($bot, 'example');

    $chat = random_int(100000, 999999);
    $fake = FakeTelegram::install(routingMessages(3, $chat));

    Updates::deliver($bot, [
        Updates::message(1, $chat, 'hi'),
        Updates::message(2, $chat, '/ping'),
    ]);

    // The failure is shown to the user once, the second plugin is not asked, and /ping still works.
    expect($fake->sentTexts())->toBe([__('telegram.replies.plugin_failed'), 'pong']);
});

it('runs a conversation: the next message goes to the step that was started', function () {
    $bot = makeBot();
    usePlugins(['example']);
    enablePlugin($bot, 'example');

    $chat = random_int(100000, 999999);
    $fake = FakeTelegram::install(routingMessages(3, $chat));

    Updates::deliver($bot, [Updates::message(1, $chat, '/ask')]);
    Updates::deliver($bot, [Updates::message(2, $chat, 'Ali')]);

    expect($fake->sentTexts())->toBe(['ما اسمك؟', 'أهلًا Ali!']);
});

it('answers the example button and shows its short notice', function () {
    $bot = makeBot();
    usePlugins(['example']);
    enablePlugin($bot, 'example');

    $chat = random_int(100000, 999999);
    $fake = FakeTelegram::install([FakeTelegram::ok(true)]);

    Updates::deliver($bot, [Updates::callback(1, $chat, 'example:tap')]);

    expect($fake->methods())->toBe(['answerCallbackQuery'])
        ->and($fake->bodiesOf('answerCallbackQuery')[0])->toContain('تم الضغط.');
});
