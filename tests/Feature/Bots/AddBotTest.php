<?php

use App\Bots\BotException;
use App\Bots\BotManager;
use App\Enums\BotStatus;
use App\Models\AuditLog;
use App\Models\Bot;
use App\Telegram\TelegramApiException;
use Illuminate\Support\Facades\DB;
use Tests\Support\FakeTelegram;

it('adds a bot from its token alone and leaves it paused', function () {
    $fake = FakeTelegram::install([
        FakeTelegram::ok(FakeTelegram::botInfo(777001, 'harbot_news_bot')),
        FakeTelegram::ok(['total_count' => 0, 'photos' => []]),
    ]);

    $bot = app(BotManager::class)->add('777001:AAHtestTokenValue0123456789abcdefgh');

    expect($bot->telegram_id)->toBe(777001)
        ->and($bot->username)->toBe('harbot_news_bot')
        ->and($bot->status)->toBe(BotStatus::Paused)
        ->and($bot->time_zone)->toBe('Asia/Bahrain')
        ->and($bot->uuid)->toMatch('/^[0-9a-f-]{36}$/')
        ->and($bot->webhook_secret)->toHaveLength(48)
        ->and($fake->methods())->toBe(['getMe', 'getUserProfilePhotos']);
});

it('stores the token encrypted and keeps it out of the audit log', function () {
    FakeTelegram::install([
        FakeTelegram::ok(FakeTelegram::botInfo(777002, 'harbot_a_bot')),
        FakeTelegram::ok(['total_count' => 0, 'photos' => []]),
    ]);

    $token = '777002:AAHtestTokenValue0123456789abcdefgh';
    $bot = app(BotManager::class)->add($token);

    $stored = DB::table('bots')->where('id', $bot->id)->value('token');

    expect($stored)->not->toContain('AAHtestTokenValue')
        ->and($bot->token)->toBe($token)
        ->and($bot->maskedToken())->toBe('777002:••••••efgh');

    $entry = AuditLog::query()->where('action', 'bot.added')->firstOrFail();

    expect(json_encode($entry->toArray(), JSON_THROW_ON_ERROR))->not->toContain('AAHtestTokenValue');
});

it('shows a clear error and stores nothing when Telegram rejects the token', function () {
    FakeTelegram::install([FakeTelegram::error(401, 'Unauthorized')]);

    expect(fn () => app(BotManager::class)->add('999999:BADtokenValueXXXXXXXXXXXXXXXXXXXXXXX'))
        ->toThrow(TelegramApiException::class, __('telegram.errors.invalid_token'));

    expect(Bot::withTrashed()->count())->toBe(0);
});

it('rejects a token of the wrong shape without calling Telegram', function () {
    $fake = FakeTelegram::install([]);

    expect(fn () => app(BotManager::class)->add('not-a-token'))
        ->toThrow(TelegramApiException::class, __('telegram.errors.invalid_token'));

    expect($fake->methods())->toBe([]);
});

it('refuses a bot that is already added', function () {
    makeBot(['telegram_id' => 777003]);
    FakeTelegram::install([FakeTelegram::ok(FakeTelegram::botInfo(777003, 'harbot_dup_bot'))]);

    expect(fn () => app(BotManager::class)->add('777003:AAHtokenValueXXXXXXXXXXXXXXXXXXXXXXXX'))
        ->toThrow(BotException::class, __('bots.errors.already_added'));
});

it('offers to restore a deleted bot with its data instead of adding it again', function () {
    $old = makeBot(['telegram_id' => 777004, 'name' => 'Old name']);
    $old->delete();

    FakeTelegram::install([FakeTelegram::ok(FakeTelegram::botInfo(777004, 'harbot_old_bot'))]);

    $caught = null;

    try {
        app(BotManager::class)->add('777004:AAHtokenValueXXXXXXXXXXXXXXXXXXXXXXXX');
    } catch (BotException $e) {
        $caught = $e;
    }

    expect($caught)->not->toBeNull()
        ->and($caught?->trashedBot?->id)->toBe($old->id)
        ->and(Bot::withTrashed()->where('telegram_id', 777004)->count())->toBe(1);
});

it('restores a deleted bot with its data and leaves it paused', function () {
    $bot = makeBot(['name' => 'Kept name', 'status' => BotStatus::Active]);
    $bot->delete();

    app(BotManager::class)->restore(Bot::withTrashed()->findOrFail($bot->id));

    $restored = Bot::query()->findOrFail($bot->id);

    expect($restored->name)->toBe('Kept name')
        ->and($restored->status)->toBe(BotStatus::Paused)
        ->and($restored->trashed())->toBeFalse();
});
