<?php

use App\Enums\BotStatus;
use App\Jobs\ProcessChatUpdates;
use App\Telegram\Updates\ChatUpdateQueue;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\Support\Updates;

beforeEach(function () {
    Queue::fake();
});

it('answers 404 for a bot that does not exist', function () {
    $this->postJson('/telegram/'.Str::uuid(), Updates::message(1, 10, '/start'))
        ->assertNotFound();

    Queue::assertNothingPushed();
});

it('answers 401 when the secret header is missing or wrong', function () {
    $bot = makeBot();
    $url = '/telegram/'.$bot->uuid;

    $this->postJson($url, Updates::message(1, 10, '/start'))
        ->assertUnauthorized();

    $this->withHeaders(['X-Telegram-Bot-Api-Secret-Token' => 'not-the-secret'])
        ->postJson($url, Updates::message(1, 10, '/start'))
        ->assertUnauthorized();

    Queue::assertNothingPushed();
});

it('answers 200 and does nothing for a paused bot, so Telegram stops retrying', function () {
    $bot = makeBot(['status' => BotStatus::Paused]);

    $this->withHeaders(['X-Telegram-Bot-Api-Secret-Token' => $bot->webhook_secret])
        ->postJson('/telegram/'.$bot->uuid, Updates::message(1, 10, '/start'))
        ->assertOk();

    Queue::assertNothingPushed();
    expect(app(ChatUpdateQueue::class)->next($bot->id, '10'))->toBeNull();
});

it('answers 200 and does nothing for a deleted bot', function () {
    $bot = makeBot();
    $secret = $bot->webhook_secret;
    $bot->delete();

    $this->withHeaders(['X-Telegram-Bot-Api-Secret-Token' => $secret])
        ->postJson('/telegram/'.$bot->uuid, Updates::message(1, 10, '/start'))
        ->assertOk();

    Queue::assertNothingPushed();
});

it('answers 400 when the body is not an update', function () {
    $bot = makeBot();

    $this->withHeaders(['X-Telegram-Bot-Api-Secret-Token' => $bot->webhook_secret])
        ->postJson('/telegram/'.$bot->uuid, ['message' => ['text' => 'no update id']])
        ->assertStatus(400);

    Queue::assertNothingPushed();
});

it('queues an accepted update for its chat and dispatches the chat job on the updates queue', function () {
    $bot = makeBot();
    $chat = (string) random_int(100000, 999999);

    $this->withHeaders(['X-Telegram-Bot-Api-Secret-Token' => $bot->webhook_secret])
        ->postJson('/telegram/'.$bot->uuid, Updates::message(41, (int) $chat, '/start'))
        ->assertOk();

    $queued = app(ChatUpdateQueue::class)->next($bot->id, $chat);

    $decoded = json_decode((string) $queued, true, flags: JSON_THROW_ON_ERROR);

    expect($queued)->toBeString()
        ->and(is_array($decoded) ? $decoded['update_id'] : null)->toBe(41);

    Queue::assertPushedOn('updates', ProcessChatUpdates::class, function (ProcessChatUpdates $job) use ($bot, $chat): bool {
        return $job->botId === $bot->id && $job->chatKey === $chat;
    });

    app(ChatUpdateQueue::class)->clear($bot->id, $chat);
});

it('ignores an update the bot has already received', function () {
    $bot = makeBot();
    $chat = random_int(100000, 999999);
    $update = Updates::message(77, $chat, '/start');
    $headers = ['X-Telegram-Bot-Api-Secret-Token' => $bot->webhook_secret];

    $this->withHeaders($headers)->postJson('/telegram/'.$bot->uuid, $update)->assertOk();
    $this->withHeaders($headers)->postJson('/telegram/'.$bot->uuid, $update)->assertOk();

    Queue::assertPushed(ProcessChatUpdates::class, 1);

    app(ChatUpdateQueue::class)->clear($bot->id, (string) $chat);
});
