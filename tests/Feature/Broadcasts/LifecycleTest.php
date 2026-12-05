<?php

use App\Broadcasts\Audience;
use App\Broadcasts\BroadcastDelivery;
use App\Broadcasts\BroadcastException;
use App\Broadcasts\BroadcastService;
use App\Conversations\ConversationLedger;
use App\Enums\BotStatus;
use App\Enums\BroadcastStatus;
use App\Enums\RecipientStatus;
use App\Jobs\SendBroadcastMessage;
use App\Models\Bot;
use App\Models\Broadcast;
use App\Models\BroadcastRecipient;
use App\Operations\OperatorSettings;
use Carbon\CarbonImmutable;
use Tests\Support\FakeTelegram;

beforeEach(function () {
    config(['platform.broadcasts.per_second' => 1000]);
});

/**
 * The owner is set, and an active bot is chosen to send alerts through.
 */
function bcOwnerAlerts(int $owner): void
{
    $alerts = makeBot();

    app(OperatorSettings::class)->setAlertsBotId($alerts->id);
    app(OperatorSettings::class)->setOwnerTelegramId($owner);
}

/**
 * A running broadcast whose recipients are already copied, as they are once sending starts.
 */
function bcRunning(Bot $bot): Broadcast
{
    $broadcast = bcBroadcast($bot, status: BroadcastStatus::Sending);

    app(Audience::class)->freeze($broadcast);
    $broadcast->update(['started_at' => now()]);

    return $broadcast;
}

it('starts a scheduled broadcast only once its time has come', function () {
    $bot = makeBot();
    $user = bcMember($bot);
    $broadcast = bcBroadcast($bot);
    $service = app(BroadcastService::class);
    $service->schedule($broadcast, CarbonImmutable::now()->addMinutes(5));
    $fake = FakeTelegram::install([bcAnswer($user->telegram_id, 1)]);

    expect($service->dispatchDue())->toBe(0)
        ->and($broadcast->refresh()->status)->toBe(BroadcastStatus::Scheduled);

    $this->travel(10)->minutes();

    expect($service->dispatchDue())->toBe(1)
        ->and($broadcast->refresh()->status)->toBe(BroadcastStatus::Completed)
        ->and($fake->methods())->toBe(['sendMessage']);
});

it('leaves a due broadcast waiting while its bot is in maintenance or paused', function () {
    $bot = makeBot(['in_maintenance' => true]);
    $user = bcMember($bot);
    $broadcast = bcBroadcast($bot);
    $service = app(BroadcastService::class);
    $service->schedule($broadcast, CarbonImmutable::now()->addMinutes(5));
    $fake = FakeTelegram::install([bcAnswer($user->telegram_id, 1)]);

    $this->travel(10)->minutes();

    expect($service->dispatchDue())->toBe(0)
        ->and($broadcast->refresh()->status)->toBe(BroadcastStatus::Scheduled);

    $bot->update(['in_maintenance' => false, 'status' => BotStatus::Paused]);

    expect($service->dispatchDue())->toBe(0);

    $bot->update(['status' => BotStatus::Active]);

    expect($service->dispatchDue())->toBe(1)
        ->and($fake->methods())->toBe(['sendMessage']);
});

it('refuses to schedule a time that has already passed', function () {
    $broadcast = bcBroadcast(makeBot());

    expect(fn () => app(BroadcastService::class)->schedule($broadcast, CarbonImmutable::now()->subMinute()))
        ->toThrow(BroadcastException::class);
});

it('refuses to start a broadcast while its bot is paused', function () {
    $bot = makeBot(['status' => BotStatus::Paused]);

    expect(fn () => app(BroadcastService::class)->start(bcBroadcast($bot)))
        ->toThrow(BroadcastException::class);
});

it('pauses a running broadcast, and resumes it to the recipients that are still waiting', function () {
    $bot = makeBot();
    $first = bcMember($bot);
    $second = bcMember($bot);
    $broadcast = bcRunning($bot);
    $service = app(BroadcastService::class);
    $fake = FakeTelegram::install([bcAnswer($first->telegram_id, 1), bcAnswer($second->telegram_id, 2)]);

    $service->pause($broadcast);

    $service->dispatchPending($broadcast);

    expect($fake->methods())->toBe([])
        ->and($broadcast->refresh()->status)->toBe(BroadcastStatus::Paused);

    $service->resume($broadcast);

    expect($broadcast->refresh()->status)->toBe(BroadcastStatus::Completed)
        ->and($broadcast->sent)->toBe(2)
        ->and($fake->methods())->toBe(['sendMessage', 'sendMessage']);
});

it('cancels the recipients not yet sent, and keeps the counts of those already sent', function () {
    $bot = makeBot();
    bcMember($bot);
    bcMember($bot);
    $broadcast = bcRunning($bot);
    $service = app(BroadcastService::class);

    $service->cancel($broadcast);

    $broadcast->refresh();

    expect($broadcast->status)->toBe(BroadcastStatus::Cancelled)
        ->and($broadcast->finished_at)->not->toBeNull()
        ->and(BroadcastRecipient::query()->where('broadcast_id', $broadcast->id)->pluck('status')->unique()->all())
        ->toBe([RecipientStatus::Cancelled]);
});

it('holds a send while the bot is in maintenance, and sends it once the bot is back', function () {
    $bot = makeBot();
    $user = bcMember($bot);
    $broadcast = bcRunning($bot);
    $bot->update(['in_maintenance' => true]);
    $fake = FakeTelegram::install([bcAnswer($user->telegram_id, 1)]);
    $recipient = BroadcastRecipient::query()->where('broadcast_id', $broadcast->id)->firstOrFail();

    (new SendBroadcastMessage($recipient->id))->handle(
        app(BroadcastDelivery::class),
        app(BroadcastService::class),
        app(ConversationLedger::class),
    );

    expect($fake->methods())->toBe([])
        ->and($recipient->refresh()->status)->toBe(RecipientStatus::Pending);
});

it('cancels a running broadcast when its bot is deleted', function () {
    $bot = makeBot();
    bcMember($bot);
    $broadcast = bcRunning($bot);
    $bot->delete();
    $fake = FakeTelegram::install([]);
    $recipient = BroadcastRecipient::query()->where('broadcast_id', $broadcast->id)->firstOrFail();

    (new SendBroadcastMessage($recipient->id))->handle(
        app(BroadcastDelivery::class),
        app(BroadcastService::class),
        app(ConversationLedger::class),
    );

    expect($broadcast->refresh()->status)->toBe(BroadcastStatus::Cancelled)
        ->and($fake->methods())->toBe([]);
});

it('tells the owner the final counts when a broadcast completes', function () {
    $owner = 880101;
    bcOwnerAlerts($owner);
    $bot = makeBot();
    $user = bcMember($bot);
    $broadcast = bcBroadcast($bot);
    $fake = FakeTelegram::install([bcAnswer($user->telegram_id, 1), bcAnswer($owner, 2)]);

    app(BroadcastService::class)->start($broadcast);

    expect($fake->sentTexts())->toHaveCount(2)
        ->and($fake->sentTexts()[1])->toContain('اكتمل البث #'.$broadcast->id);
});
