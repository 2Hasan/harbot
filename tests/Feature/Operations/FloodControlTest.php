<?php

use App\Models\Bot;
use App\Models\BotUser;
use App\Models\Message;
use App\Models\TelegramUser;
use App\Operations\OperatorSettings;
use GuzzleHttp\Psr7\Response;
use Illuminate\Support\Facades\RateLimiter;
use Tests\Support\FakeTelegram;
use Tests\Support\Updates;

/**
 * The answer Telegram gives to a sendMessage, for a chat of the given type.
 */
function opsSent(int $chatId, int $messageId, string $text = 'ok', string $type = 'private'): Response
{
    return FakeTelegram::ok([
        'message_id' => $messageId,
        'date' => 1765000000,
        'chat' => ['id' => $chatId, 'type' => $type, 'title' => 'Test group'],
        'text' => $text,
    ]);
}

/**
 * How many of the user's stored incoming messages are marked as rate-limited.
 */
function opsLimitedCount(Bot $bot, int $telegramId): int
{
    return Message::query()
        ->where('bot_id', $bot->id)
        ->where('direction', 'in')
        ->where('is_rate_limited', true)
        ->whereIn('telegram_user_id', TelegramUser::query()->select('id')->where('telegram_id', $telegramId))
        ->count();
}

it('ignores a user who passes the limit, tells them once, and marks each ignored message', function () {
    $bot = makeBot(['flood_limit' => 2, 'flood_cooldown' => 60]);
    $chat = 610001;
    $fake = FakeTelegram::install([opsSent($chat, 90, __('operations.flood.notice'))]);

    foreach ([1, 2, 3, 4] as $updateId) {
        Updates::deliver($bot, [Updates::message($updateId, $chat, 'رسالة '.$updateId)]);
    }

    $record = BotUser::query()->where('bot_id', $bot->id)->firstOrFail();

    expect($fake->sentTexts())->toBe([__('operations.flood.notice')])
        ->and(Message::query()->where('bot_id', $bot->id)->where('direction', 'in')->count())->toBe(4)
        ->and(opsLimitedCount($bot, $chat))->toBe(2)
        ->and($record->rate_limited_count)->toBe(1);
});

it('lets the owner through the limit', function () {
    $bot = makeBot(['flood_limit' => 1]);
    $chat = 610002;
    app(OperatorSettings::class)->setOwnerTelegramId($chat);
    FakeTelegram::install([]);

    foreach ([1, 2, 3] as $updateId) {
        Updates::deliver($bot, [Updates::message($updateId, $chat, 'رسالة '.$updateId)]);
    }

    expect(opsLimitedCount($bot, $chat))->toBe(0);
});

it('ignores a group member over the limit without a reply, and still marks their messages', function () {
    $bot = makeBot(['flood_limit' => 1]);
    $chat = 610003;
    $fake = FakeTelegram::install([]);

    foreach ([1, 2] as $updateId) {
        Updates::deliver($bot, [Updates::message($updateId, $chat, 'رسالة '.$updateId, 'supergroup')]);
    }

    expect($fake->sentTexts())->toBe([])
        ->and(opsLimitedCount($bot, $chat))->toBe(1);
});

it('counts each time a user hits the limit, so repeat offenders can be seen', function () {
    $bot = makeBot(['flood_limit' => 1, 'flood_cooldown' => 60]);
    $chat = 610004;
    $fake = FakeTelegram::install([opsSent($chat, 91), opsSent($chat, 92)]);

    Updates::deliver($bot, [Updates::message(1, $chat, 'أولى')]);
    Updates::deliver($bot, [Updates::message(2, $chat, 'ثانية')]);

    // The cooldown ends. The user sends one message, which is allowed, and then one more, which passes the limit again.
    RateLimiter::clear('flood-cooling:'.$bot->id.':'.$chat);
    RateLimiter::clear('flood:'.$bot->id.':'.$chat);

    Updates::deliver($bot, [Updates::message(3, $chat, 'ثالثة')]);
    Updates::deliver($bot, [Updates::message(4, $chat, 'رابعة')]);

    expect(count($fake->sentTexts()))->toBe(2)
        ->and(BotUser::query()->where('bot_id', $bot->id)->firstOrFail()->rate_limited_count)->toBe(2);
});
