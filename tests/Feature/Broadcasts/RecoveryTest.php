<?php

use App\Broadcasts\Audience;
use App\Broadcasts\BroadcastService;
use App\Enums\BroadcastStatus;
use App\Enums\RecipientStatus;
use App\Jobs\PrepareBroadcast;
use App\Jobs\SendBroadcastMessage;
use App\Models\BroadcastRecipient;
use Illuminate\Support\Facades\Queue;

it('copies the recipients on resume when the pause came before they were copied', function () {
    Queue::fake();

    $bot = makeBot();
    bcMember($bot);
    $broadcast = bcBroadcast($bot);
    $service = app(BroadcastService::class);

    $service->start($broadcast);
    $service->pause($broadcast->refresh());
    $service->resume($broadcast->refresh());

    Queue::assertPushed(PrepareBroadcast::class, 2);

    (new PrepareBroadcast($broadcast->id))->handle(app(Audience::class), $service);

    expect($broadcast->refresh()->total)->toBe(1)
        ->and(BroadcastRecipient::query()->where('broadcast_id', $broadcast->id)->count())->toBe(1);

    Queue::assertPushed(SendBroadcastMessage::class, 1);
});

it('copies the recipients once when the job runs twice', function () {
    Queue::fake();

    $bot = makeBot();
    bcMember($bot);
    $broadcast = bcBroadcast($bot, status: BroadcastStatus::Sending);

    foreach ([1, 2] as $run) {
        (new PrepareBroadcast($broadcast->id))->handle(app(Audience::class), app(BroadcastService::class));
    }

    expect($broadcast->refresh()->total)->toBe(1)
        ->and(BroadcastRecipient::query()->where('broadcast_id', $broadcast->id)->count())->toBe(1);
});

it('finishes a broadcast whose last message could not be sent within a day', function () {
    $bot = makeBot();
    bcMember($bot);
    $broadcast = bcBroadcast($bot, status: BroadcastStatus::Sending);
    $broadcast->update(['started_at' => now()]);
    app(Audience::class)->freeze($broadcast);
    $recipient = BroadcastRecipient::query()->where('broadcast_id', $broadcast->id)->sole();

    (new SendBroadcastMessage($recipient->id))->failed(null);

    expect($recipient->refresh()->status)->toBe(RecipientStatus::Failed)
        ->and($broadcast->refresh()->status)->toBe(BroadcastStatus::Completed)
        ->and($broadcast->failed)->toBe(1);
});
