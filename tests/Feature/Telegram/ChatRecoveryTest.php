<?php

use App\Jobs\ProcessChatUpdates;
use App\Models\Message;
use App\Telegram\Updates\ChatUpdateQueue;
use Illuminate\Queue\TimeoutExceededException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use Tests\Support\FakeTelegram;
use Tests\Support\Updates;

it('takes an update out of the queue before it runs, so one that hangs is never run again', function () {
    $bot = makeBot();
    $chat = random_int(100000, 999999);
    $waiting = null;

    FakeTelegram::install([FakeTelegram::ok(['message_id' => 1, 'date' => 1765000000, 'chat' => ['id' => $chat, 'type' => 'private', 'first_name' => 'Ali']])]);

    // The message is recorded while the update runs. Nothing may be waiting by then.
    Message::creating(function () use (&$waiting, $bot, $chat): void {
        $waiting ??= app(ChatUpdateQueue::class)->hasPending($bot->id, (string) $chat);
    });

    Updates::deliver($bot, [Updates::message(1, $chat, '/start')]);

    expect($waiting)->toBeFalse();
});

it('frees the chat and goes on with the rest after a worker is stopped by the timeout', function () {
    Queue::fake();

    $queue = app(ChatUpdateQueue::class);
    $chat = (string) random_int(100000, 999999);

    $queue->push(1, $chat, 2, '{}');
    $queue->lock(1, $chat)->get();

    (new ProcessChatUpdates(1, $chat))->failed(new TimeoutExceededException);

    Queue::assertPushed(ProcessChatUpdates::class, 1);
    expect($queue->lock(1, $chat)->get())->toBeTrue();

    $queue->clear(1, $chat);
});

it('leaves the lock alone after any other failure, because it was released already', function () {
    Queue::fake();

    $queue = app(ChatUpdateQueue::class);
    $chat = (string) random_int(100000, 999999);

    $queue->push(1, $chat, 2, '{}');
    $queue->lock(1, $chat)->get();

    (new ProcessChatUpdates(1, $chat))->failed(new RuntimeException('the database is down'));

    Queue::assertNothingPushed();
    expect($queue->lock(1, $chat)->get())->toBeFalse();

    $queue->clear(1, $chat);
});

it('starts no session and sends no cookie to Telegram', function () {
    Queue::fake();

    $bot = makeBot();

    $response = $this->postJson($bot->webhookUrl(), Updates::message(7, 5001, '/start'), [
        'X-Telegram-Bot-Api-Secret-Token' => $bot->webhook_secret,
    ]);

    $response->assertOk();
    expect($response->headers->getCookies())->toBe([]);

    app(ChatUpdateQueue::class)->clear($bot->id, '5001');
});

it('accepts an update again after it could not be queued', function () {
    $bot = makeBot();

    Redis::shouldReceive('zadd')->once()->andThrow(new RuntimeException('redis is down'));

    $this->postJson($bot->webhookUrl(), Updates::message(8, 5002, '/start'), [
        'X-Telegram-Bot-Api-Secret-Token' => $bot->webhook_secret,
    ])->assertServerError();

    expect(Cache::has('telegram:seen:'.$bot->id.':8'))->toBeFalse();
});
