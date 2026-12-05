<?php

use App\Conversations\MessageRetention;
use App\Filament\Pages\MessageRetentionPage;
use App\Models\Bot;
use App\Models\Chat;
use App\Models\Message;
use App\Models\User;
use App\Settings\AppSettings;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

/**
 * A stored message, dated the given number of days ago.
 */
function retentionMessage(Bot $bot, int $daysAgo): Message
{
    $chat = Chat::query()->firstOrCreate(
        ['bot_id' => $bot->id, 'telegram_chat_id' => 900001],
        ['type' => 'private'],
    );

    $message = Message::query()->create([
        'bot_id' => $bot->id,
        'chat_id' => $chat->id,
        'direction' => 'in',
        'type' => 'text',
        'text' => 'قديمة أو حديثة',
    ]);

    DB::table('messages')->where('id', $message->id)->update(['created_at' => now()->subDays($daysAgo)]);

    return $message->refresh();
}

it('keeps messages for 90 days unless the setting says otherwise', function () {
    expect(app(MessageRetention::class)->days())->toBe(90);
});

it('deletes the messages older than the retention period, and keeps the rest', function () {
    $bot = makeBot();
    $old = retentionMessage($bot, 100);
    $recent = retentionMessage($bot, 10);

    $deleted = app(MessageRetention::class)->prune();

    expect($deleted)->toBe(1)
        ->and(Message::query()->whereKey($old->id)->exists())->toBeFalse()
        ->and(Message::query()->whereKey($recent->id)->exists())->toBeTrue();
});

it('applies a shorter retention period set in the panel', function () {
    $bot = makeBot();
    $message = retentionMessage($bot, 40);

    app(MessageRetention::class)->setDays(30);
    app(MessageRetention::class)->prune();

    expect(app(MessageRetention::class)->days())->toBe(30)
        ->and(Message::query()->whereKey($message->id)->exists())->toBeFalse();
});

it('refuses a retention period outside the allowed range', function () {
    app(MessageRetention::class)->setDays(0);
})->throws(InvalidArgumentException::class);

it('keeps the stored setting in the settings table, not in the environment', function () {
    app(MessageRetention::class)->setDays(45);

    expect(app(AppSettings::class)->get(MessageRetention::KEY))->toBe(45);
});

it('prunes from the command, and reports what it deleted', function () {
    $bot = makeBot();
    retentionMessage($bot, 200);

    expect(Artisan::call('messages:prune'))->toBe(0);
    expect(Artisan::output())->toContain('Deleted 1 messages older than 90 days.');
});

it('is scheduled once a day', function () {
    $event = collect(app(Schedule::class)->events())
        ->first(fn (Event $event): bool => str_contains((string) $event->command, 'messages:prune'));

    expect($event)->not->toBeNull()
        ->and($event?->expression)->toBe('0 0 * * *');
});

it('sets the retention period from the panel page', function () {
    $this->actingAs(User::factory()->create());

    Livewire::test(MessageRetentionPage::class)
        ->callAction('edit', data: ['days' => 60])
        ->assertHasNoActionErrors();

    expect(app(MessageRetention::class)->days())->toBe(60);
});
