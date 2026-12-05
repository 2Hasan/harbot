<?php

use App\Enums\UserStatus;
use App\Models\BotUser;
use App\Models\Message;
use App\Models\TelegramUser;
use App\Operations\OperatorSettings;
use GuzzleHttp\Psr7\Response;
use Tests\Support\FakeTelegram;
use Tests\Support\Updates;

/**
 * The answer Telegram gives to a sendMessage in a private chat.
 */
function maintenanceSent(int $chatId, int $messageId, string $text): Response
{
    return FakeTelegram::ok([
        'message_id' => $messageId,
        'date' => 1765000000,
        'chat' => ['id' => $chatId, 'type' => 'private', 'first_name' => 'Ali'],
        'text' => $text,
    ]);
}

it('answers a user with the default maintenance message, and dispatches nothing', function () {
    $bot = makeBot(['in_maintenance' => true]);
    $chat = 620001;
    $fake = FakeTelegram::install([maintenanceSent($chat, 90, __('operations.maintenance.default'))]);

    Updates::deliver($bot, [Updates::message(1, $chat, '/help')]);

    expect($fake->sentTexts())->toBe([__('operations.maintenance.default')])
        ->and(Message::query()->where('bot_id', $bot->id)->where('direction', 'in')->count())->toBe(1);
});

it('uses the maintenance message the bot was given', function () {
    $bot = makeBot(['in_maintenance' => true, 'maintenance_message' => 'نعود بعد ساعة']);
    $chat = 620002;
    $fake = FakeTelegram::install([maintenanceSent($chat, 90, 'نعود بعد ساعة')]);

    Updates::deliver($bot, [Updates::message(1, $chat, '/start')]);

    expect($fake->sentTexts())->toBe(['نعود بعد ساعة']);
});

it('lets the owner keep using the bot during maintenance', function () {
    $bot = makeBot(['in_maintenance' => true]);
    $chat = 620003;
    app(OperatorSettings::class)->setOwnerTelegramId($chat);
    $fake = FakeTelegram::install([maintenanceSent($chat, 90, 'تمت المساعدة')]);

    Updates::deliver($bot, [Updates::message(1, $chat, '/help')]);

    expect($fake->sentTexts())->toHaveCount(1)
        ->and($fake->sentTexts())->not->toBe([__('operations.maintenance.default')]);
});

it('stays silent in a group during maintenance, and still records the message', function () {
    $bot = makeBot(['in_maintenance' => true]);
    $chat = 620004;
    $fake = FakeTelegram::install([]);

    Updates::deliver($bot, [Updates::message(1, $chat, '/help', 'supergroup')]);

    expect($fake->sentTexts())->toBe([])
        ->and(Message::query()->where('bot_id', $bot->id)->where('direction', 'in')->count())->toBe(1);
});

it('still records a user who blocks the bot during maintenance', function () {
    $bot = makeBot(['in_maintenance' => true]);
    $chat = 620005;
    FakeTelegram::install([]);

    Updates::deliver($bot, [[
        'update_id' => 1,
        'my_chat_member' => [
            'chat' => ['id' => $chat, 'type' => 'private', 'first_name' => 'Ali'],
            'from' => ['id' => $chat, 'is_bot' => false, 'first_name' => 'Ali'],
            'date' => 1765000000,
            'old_chat_member' => ['user' => ['id' => $chat, 'is_bot' => false, 'first_name' => 'Ali'], 'status' => 'member'],
            'new_chat_member' => ['user' => ['id' => $chat, 'is_bot' => false, 'first_name' => 'Ali'], 'status' => 'kicked', 'until_date' => 0],
        ],
    ]]);

    $status = BotUser::query()
        ->where('bot_id', $bot->id)
        ->whereIn('telegram_user_id', TelegramUser::query()->select('id')->where('telegram_id', $chat))
        ->value('status');

    expect($status)->toBe(UserStatus::BlockedBot);
});

it('answers a button press during maintenance with the maintenance message', function () {
    $bot = makeBot(['in_maintenance' => true]);
    $chat = 620006;
    $fake = FakeTelegram::install([FakeTelegram::ok(true)]);

    Updates::deliver($bot, [Updates::callback(1, $chat, 'example:tap')]);

    expect($fake->methods())->toContain('answerCallbackQuery')
        ->and($fake->bodiesOf('answerCallbackQuery')[0])->toContain(__('operations.maintenance.default'));
});
