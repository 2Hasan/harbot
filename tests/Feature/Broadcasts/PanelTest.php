<?php

use App\Enums\BroadcastStatus;
use App\Filament\Resources\Broadcasts\Pages\CreateBroadcast;
use App\Filament\Resources\Broadcasts\Pages\ListBroadcasts;
use App\Filament\Resources\Broadcasts\Pages\ViewBroadcast;
use App\Models\Broadcast;
use App\Models\User;
use Carbon\CarbonImmutable;
use Livewire\Livewire;
use Tests\Support\FakeTelegram;

beforeEach(function () {
    $this->actingAs(User::factory()->create());
    config(['platform.broadcasts.per_second' => 1000]);
});

it('lists the broadcasts', function () {
    bcBroadcast(makeBot());

    Livewire::test(ListBroadcasts::class)->assertSuccessful();
});

it('saves a draft from the composer, with its text and buttons', function () {
    $bot = makeBot();

    Livewire::test(CreateBroadcast::class)
        ->fillForm([
            'bot_id' => $bot->id,
            'text' => '<b>مرحبًا</b>',
            'buttons' => [['text' => 'الموقع', 'url' => 'https://harbot.test']],
        ])
        ->callAction('draft');

    $broadcast = Broadcast::query()->firstOrFail();

    expect($broadcast->status)->toBe(BroadcastStatus::Draft)
        ->and($broadcast->contentValue()->text)->toBe('<b>مرحبًا</b>')
        ->and($broadcast->contentValue()->buttons)->toBe([['text' => 'الموقع', 'url' => 'https://harbot.test']]);
});

it('keeps nothing when the text is not valid for Telegram', function () {
    $bot = makeBot();

    Livewire::test(CreateBroadcast::class)
        ->fillForm(['bot_id' => $bot->id, 'text' => 'a < b'])
        ->callAction('draft');

    expect(Broadcast::query()->count())->toBe(0);
});

it('schedules a broadcast for a time typed in the bot\'s time zone', function () {
    $bot = makeBot(['time_zone' => 'Asia/Bahrain']);
    $typed = CarbonImmutable::now('Asia/Bahrain')->addDay()->setTime(9, 30);

    Livewire::test(CreateBroadcast::class)
        ->fillForm([
            'bot_id' => $bot->id,
            'text' => 'موعد لاحق',
            'send_at' => $typed->format('Y-m-d H:i:s'),
        ])
        ->callAction('schedule');

    $broadcast = Broadcast::query()->firstOrFail();

    expect($broadcast->status)->toBe(BroadcastStatus::Scheduled)
        ->and($broadcast->scheduled_at?->utc()->toIso8601String())->toBe($typed->utc()->toIso8601String());
});

it('sends from the composer to the audience', function () {
    $bot = makeBot();
    $user = bcMember($bot);
    FakeTelegram::install([bcAnswer($user->telegram_id, 1)]);

    Livewire::test(CreateBroadcast::class)
        ->fillForm(['bot_id' => $bot->id, 'text' => 'مرحبًا بالجميع'])
        ->callAction('send');

    $broadcast = Broadcast::query()->firstOrFail();

    expect($broadcast->status)->toBe(BroadcastStatus::Completed)
        ->and($broadcast->sent)->toBe(1);
});

it('pauses a running broadcast from its page', function () {
    $bot = makeBot();
    bcMember($bot);
    $broadcast = bcRunning($bot);

    Livewire::test(ViewBroadcast::class, ['record' => $broadcast->getKey()])
        ->callAction('pause');

    expect($broadcast->refresh()->status)->toBe(BroadcastStatus::Paused);
});
