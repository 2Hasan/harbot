<?php

use App\Broadcasts\Audience;
use App\Broadcasts\AudienceFilters;
use App\Broadcasts\BroadcastContent;
use App\Broadcasts\BroadcastDelivery;
use App\Broadcasts\BroadcastService;
use App\Conversations\ConversationLedger;
use App\Enums\BroadcastStatus;
use App\Enums\RecipientStatus;
use App\Enums\UserStatus;
use App\Jobs\SendBroadcastMessage;
use App\Models\BotUser;
use App\Models\Broadcast;
use App\Models\BroadcastRecipient;
use Illuminate\Support\Facades\Storage;
use Tests\Support\FakeTelegram;

beforeEach(function () {
    // These tests check counts and order, not timing, so the per-second limit is lifted.
    config(['platform.broadcasts.per_second' => 1000]);
});

it('sends to every recipient, counts each one, and completes the broadcast', function () {
    $bot = makeBot();
    $first = bcMember($bot);
    $second = bcMember($bot);
    $broadcast = bcBroadcast($bot);
    $fake = FakeTelegram::install([bcAnswer($first->telegram_id, 1), bcAnswer($second->telegram_id, 2)]);

    app(BroadcastService::class)->start($broadcast);

    $broadcast->refresh();

    expect($broadcast->status)->toBe(BroadcastStatus::Completed)
        ->and([$broadcast->total, $broadcast->sent, $broadcast->failed, $broadcast->blocked])->toBe([2, 2, 0, 0])
        ->and($fake->methods())->toBe(['sendMessage', 'sendMessage']);
});

it('marks a user who blocked the bot, and sends them nothing more from this bot', function () {
    $bot = makeBot();
    $user = bcMember($bot);
    $broadcast = bcBroadcast($bot);
    FakeTelegram::install([FakeTelegram::error(403, 'Forbidden: bot was blocked by the user')]);

    app(BroadcastService::class)->start($broadcast);

    $recipient = BroadcastRecipient::query()->where('broadcast_id', $broadcast->id)->firstOrFail();

    expect($recipient->status)->toBe(RecipientStatus::Blocked)
        ->and($broadcast->refresh()->blocked)->toBe(1)
        ->and(BotUser::query()->where('bot_id', $bot->id)->where('telegram_user_id', $user->id)->value('status'))
        ->toBe(UserStatus::BlockedBot);
});

it('records any other refusal as failed, with Telegram\'s reason', function () {
    $bot = makeBot();
    bcMember($bot);
    $broadcast = bcBroadcast($bot);
    FakeTelegram::install([FakeTelegram::error(400, 'Bad Request: chat not found')]);

    app(BroadcastService::class)->start($broadcast);

    $recipient = BroadcastRecipient::query()->where('broadcast_id', $broadcast->id)->firstOrFail();

    expect($recipient->status)->toBe(RecipientStatus::Failed)
        ->and($recipient->error)->toContain('chat not found')
        ->and($broadcast->refresh()->failed)->toBe(1);
});

it('waits out a flood-control answer, then sends once more', function () {
    $bot = makeBot();
    $user = bcMember($bot);
    $broadcast = bcBroadcast($bot);
    $fake = FakeTelegram::install([FakeTelegram::tooManyRequests(1), bcAnswer($user->telegram_id, 1)]);

    app(BroadcastService::class)->start($broadcast);

    $recipient = BroadcastRecipient::query()->where('broadcast_id', $broadcast->id)->firstOrFail();

    expect($recipient->status)->toBe(RecipientStatus::Sent)
        ->and($broadcast->refresh()->sent)->toBe(1)
        ->and($fake->methods())->toBe(['sendMessage', 'sendMessage']);
});

it('never sends to the same recipient twice, even when its job runs again', function () {
    $bot = makeBot();
    $user = bcMember($bot);
    $broadcast = bcBroadcast($bot);
    $fake = FakeTelegram::install([bcAnswer($user->telegram_id, 1)]);

    app(BroadcastService::class)->start($broadcast);

    $recipient = BroadcastRecipient::query()->where('broadcast_id', $broadcast->id)->firstOrFail();

    (new SendBroadcastMessage($recipient->id))->handle(
        app(BroadcastDelivery::class),
        app(BroadcastService::class),
        app(ConversationLedger::class),
    );

    expect($fake->methods())->toBe(['sendMessage']);
});

it('uploads the photo once, and every later recipient is sent the stored file_id', function () {
    Storage::fake('local');
    Storage::disk('local')->put('broadcasts/harbot.jpg', 'fake-image-bytes');

    $bot = makeBot();
    $first = bcMember($bot);
    bcMember($bot);

    $broadcast = Broadcast::query()->create([
        'bot_id' => $bot->id,
        'content' => (new BroadcastContent('صورة', 'broadcasts/harbot.jpg', null, []))->toArray(),
        'filters' => (new AudienceFilters(null, null, [], []))->toArray(),
        'status' => BroadcastStatus::Draft,
    ]);

    $uploaded = FakeTelegram::ok([
        'message_id' => 1,
        'date' => 1765000000,
        'chat' => ['id' => $first->telegram_id, 'type' => 'private', 'first_name' => 'عضو'],
        'photo' => [['file_id' => 'AgACphoto1', 'file_unique_id' => 'u1', 'width' => 10, 'height' => 10]],
    ]);
    $fake = FakeTelegram::install([$uploaded, bcAnswer($first->telegram_id, 2)]);

    app(BroadcastService::class)->start($broadcast);

    $bodies = $fake->bodiesOf('sendPhoto');

    expect($broadcast->refresh()->content['photo_file_id'])->toBe('AgACphoto1')
        ->and($fake->methods())->toBe(['sendPhoto', 'sendPhoto'])
        ->and($bodies[0])->toContain('harbot.jpg')
        ->and($bodies[1])->toContain('AgACphoto1');
});

it('keeps sending while one recipient fails', function () {
    $bot = makeBot();
    $first = bcMember($bot);
    $second = bcMember($bot);
    $broadcast = bcBroadcast($bot);
    FakeTelegram::install([
        FakeTelegram::error(400, 'Bad Request: chat not found'),
        bcAnswer($second->telegram_id, 2),
    ]);

    app(BroadcastService::class)->start($broadcast);

    $broadcast->refresh();

    expect($broadcast->status)->toBe(BroadcastStatus::Completed)
        ->and([$broadcast->sent, $broadcast->failed])->toBe([1, 1]);
});

it('closes a recipient whose worker stopped mid-send as failed, not as sent again', function () {
    $bot = makeBot();
    $user = bcMember($bot);
    $broadcast = bcBroadcast($bot, status: BroadcastStatus::Sending);
    app(Audience::class)->freeze($broadcast);
    $broadcast->update(['started_at' => now()]);
    BroadcastRecipient::query()->where('broadcast_id', $broadcast->id)->update([
        'status' => RecipientStatus::Sending->value,
        'updated_at' => now()->subHour(),
    ]);
    $fake = FakeTelegram::install([]);

    expect(app(BroadcastService::class)->recoverStuck())->toBe(1);

    $recipient = BroadcastRecipient::query()->where('broadcast_id', $broadcast->id)->firstOrFail();

    expect($recipient->status)->toBe(RecipientStatus::Failed)
        ->and($recipient->error)->toContain('outcome is unknown')
        ->and($broadcast->refresh()->status)->toBe(BroadcastStatus::Completed)
        ->and($fake->methods())->toBe([]);
});
