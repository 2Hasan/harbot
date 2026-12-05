<?php

use App\Enums\MessageDirection;
use App\Enums\MessageSource;
use App\Enums\MessageType;
use App\Enums\UserStatus;
use App\Models\Bot;
use App\Models\BotUser;
use App\Models\Chat;
use App\Models\Message;
use App\Models\TelegramUser;
use App\Telegram\BotClientFactory;
use GuzzleHttp\Psr7\Response;
use Tests\Support\FakeTelegram;
use Tests\Support\Updates;

/**
 * The bot's record of one Telegram user, or null when the bot has never seen them.
 */
function conversationRecordOf(Bot $bot, int $telegramId): ?BotUser
{
    return BotUser::query()
        ->where('bot_id', $bot->id)
        ->whereIn('telegram_user_id', TelegramUser::query()->select('id')->where('telegram_id', $telegramId))
        ->first();
}

/**
 * The answer Telegram gives to a sendMessage in a private chat.
 */
function conversationSent(int $chatId, int $messageId, string $text): Response
{
    return FakeTelegram::ok([
        'message_id' => $messageId,
        'date' => 1765000000,
        'chat' => ['id' => $chatId, 'type' => 'private', 'first_name' => 'Ali'],
        'text' => $text,
    ]);
}

/**
 * A my_chat_member update: the user blocked the bot ("kicked"), or started it again ("member").
 *
 * @return array<string, mixed>
 */
function conversationMembership(int $updateId, int $chatId, string $status): array
{
    $user = ['id' => $chatId, 'is_bot' => false, 'first_name' => 'Ali'];
    $newMember = ['user' => $user, 'status' => $status];

    if ($status === 'kicked') {
        $newMember['until_date'] = 0;
    }

    return [
        'update_id' => $updateId,
        'my_chat_member' => [
            'chat' => ['id' => $chatId, 'type' => 'private', 'first_name' => 'Ali'],
            'from' => $user,
            'date' => 1765000000,
            'old_chat_member' => ['user' => $user, 'status' => 'member'],
            'new_chat_member' => $newMember,
        ],
    ];
}

it('records the user, the chat, and the message of an incoming text', function () {
    $bot = makeBot();
    $chat = 555001;
    FakeTelegram::install([]);

    Updates::deliver($bot, [Updates::message(1, $chat, 'مرحبا بالجميع')]);

    $record = conversationRecordOf($bot, $chat);
    $message = Message::query()->where('bot_id', $bot->id)->firstOrFail();

    expect(TelegramUser::query()->where('telegram_id', $chat)->value('first_name'))->toBe('Ali')
        ->and($record?->status)->toBe(UserStatus::Active)
        ->and($record?->message_count)->toBe(1)
        ->and(Chat::query()->where('bot_id', $bot->id)->where('telegram_chat_id', $chat)->value('type'))->toBe('private')
        ->and($message->direction)->toBe(MessageDirection::In)
        ->and($message->type)->toBe(MessageType::Text)
        ->and($message->text)->toBe('مرحبا بالجميع')
        ->and($message->search_text)->toBe('مرحبا بالجميع')
        ->and($message->telegram_user_id)->toBe($record?->telegram_user_id);
});

it('counts each message, and keeps the first seen time', function () {
    $bot = makeBot();
    $chat = 555002;
    FakeTelegram::install([]);

    Updates::deliver($bot, [Updates::message(1, $chat, 'أهلا')]);
    $firstSeen = conversationRecordOf($bot, $chat)?->first_seen_at?->toDateTimeString();

    Updates::deliver($bot, [Updates::message(2, $chat, 'مرحبا')]);

    $record = conversationRecordOf($bot, $chat);

    expect($record?->message_count)->toBe(2)
        ->and($record?->first_seen_at?->toDateTimeString())->toBe($firstSeen);
});

it('stores an edit on the original message, and does not dispatch it', function () {
    $bot = makeBot();
    $chat = 555003;
    $fake = FakeTelegram::install([conversationSent($chat, 12, 'تمت المساعدة')]);

    Updates::deliver($bot, [Updates::message(10, $chat, '/help')]);

    $edit = [
        'update_id' => 11,
        'edited_message' => [
            'message_id' => 10,
            'date' => 1765000000,
            'chat' => ['id' => $chat, 'type' => 'private', 'first_name' => 'Ali'],
            'from' => ['id' => $chat, 'is_bot' => false, 'first_name' => 'Ali'],
            'text' => 'تعديل',
        ],
    ];
    Updates::deliver($bot, [$edit]);

    $incoming = Message::query()
        ->where('bot_id', $bot->id)
        ->where('direction', MessageDirection::In->value)
        ->get();

    // Only the original /help was answered. The edit is kept in history and not dispatched.
    expect(count($fake->sentTexts()))->toBe(1)
        ->and($incoming)->toHaveCount(1)
        ->and($incoming->first()?->text)->toBe('تعديل')
        ->and($incoming->first()?->is_edited)->toBeTrue()
        ->and($incoming->first()?->edited_at)->not->toBeNull();
});

it('records a banned user, and dispatches nothing from them until the ban is lifted', function () {
    $bot = makeBot();
    $chat = 555004;
    $fake = FakeTelegram::install([
        conversationSent($chat, 101, 'أهلًا بك'),
        conversationSent($chat, 103, 'تمت المساعدة'),
    ]);

    Updates::deliver($bot, [Updates::message(100, $chat, '/start')]);

    conversationRecordOf($bot, $chat)?->update(['status' => UserStatus::Banned]);

    Updates::deliver($bot, [Updates::message(102, $chat, '/help')]);

    expect(count($fake->sentTexts()))->toBe(1)
        ->and(Message::query()->where('bot_id', $bot->id)->where('direction', MessageDirection::In->value)->count())->toBe(2)
        ->and(conversationRecordOf($bot, $chat)?->status)->toBe(UserStatus::Banned);

    conversationRecordOf($bot, $chat)?->update(['status' => UserStatus::Active]);

    Updates::deliver($bot, [Updates::message(104, $chat, '/help')]);

    expect(count($fake->sentTexts()))->toBe(2);
});

it('keeps a ban when the user blocks the bot', function () {
    $bot = makeBot();
    $chat = 555005;
    FakeTelegram::install([]);

    Updates::deliver($bot, [Updates::message(1, $chat, 'مرحبا')]);
    conversationRecordOf($bot, $chat)?->update(['status' => UserStatus::Banned]);

    Updates::deliver($bot, [conversationMembership(2, $chat, 'kicked')]);
    Updates::deliver($bot, [conversationMembership(3, $chat, 'member')]);

    expect(conversationRecordOf($bot, $chat)?->status)->toBe(UserStatus::Banned);
});

it('marks a user who blocked the bot, and returns them to active when they write again', function () {
    $bot = makeBot();
    $chat = 555006;
    FakeTelegram::install([]);

    Updates::deliver($bot, [Updates::message(1, $chat, 'مرحبا')]);
    Updates::deliver($bot, [conversationMembership(2, $chat, 'kicked')]);
    $whileBlocked = conversationRecordOf($bot, $chat)?->status;

    Updates::deliver($bot, [Updates::message(3, $chat, 'عدت')]);

    expect($whileBlocked)->toBe(UserStatus::BlockedBot)
        ->and(conversationRecordOf($bot, $chat)?->status)->toBe(UserStatus::Active);
});

it('records what the bot sends, with where it came from', function () {
    $bot = makeBot();
    $chat = 555007;
    FakeTelegram::install([conversationSent($chat, 22, 'تمت المساعدة')]);

    Updates::deliver($bot, [Updates::message(21, $chat, '/help')]);

    $outgoing = Message::query()
        ->where('bot_id', $bot->id)
        ->where('direction', MessageDirection::Out->value)
        ->firstOrFail();

    expect($outgoing->source)->toBe(MessageSource::System)
        ->and($outgoing->telegram_message_id)->toBe(22)
        ->and($outgoing->text)->toBe('تمت المساعدة')
        ->and($outgoing->telegram_user_id)->toBe(conversationRecordOf($bot, $chat)?->telegram_user_id);
});

it('records a plugin reply as sent by the plugin', function () {
    usePlugins(['example']);
    $bot = makeBot();
    enablePlugin($bot, 'example');
    $chat = 555008;
    FakeTelegram::install([conversationSent($chat, 32, 'pong')]);

    Updates::deliver($bot, [Updates::message(31, $chat, '/ping')]);

    $outgoing = Message::query()
        ->where('bot_id', $bot->id)
        ->where('direction', MessageDirection::Out->value)
        ->firstOrFail();

    expect($outgoing->source)->toBe(MessageSource::Plugin)
        ->and($outgoing->text)->toBe('pong');
});

it('records a button press as an incoming callback', function () {
    $bot = makeBot();
    $chat = 555009;
    FakeTelegram::install([FakeTelegram::ok(true)]);

    Updates::deliver($bot, [Updates::callback(41, $chat, 'example:tap')]);

    $callback = Message::query()->where('bot_id', $bot->id)->firstOrFail();

    expect($callback->type)->toBe(MessageType::Callback)
        ->and($callback->direction)->toBe(MessageDirection::In)
        ->and($callback->text)->toBe('example:tap')
        ->and(conversationRecordOf($bot, $chat)?->message_count)->toBe(1);
});

it('records an edit the bot makes to its own message, marks it, and never stores the token', function () {
    $bot = makeBot();
    $chat = 555010;
    FakeTelegram::install([
        conversationSent($chat, 51, 'الأولى'),
        FakeTelegram::ok([
            'message_id' => 51,
            'date' => 1765000000,
            'chat' => ['id' => $chat, 'type' => 'private', 'first_name' => 'Ali'],
            'text' => 'الثانية',
        ]),
    ]);

    $client = app(BotClientFactory::class)->make($bot->token, $bot->username, $bot);
    $client->sendMessage('الأولى', chat_id: $chat);
    $client->editMessageText('الثانية', chat_id: $chat, message_id: 51);

    $rows = Message::query()->where('bot_id', $bot->id)->get();

    expect($rows)->toHaveCount(1)
        ->and($rows->first()?->text)->toBe('الثانية')
        ->and($rows->first()?->is_edited)->toBeTrue()
        ->and($rows->first()?->source)->toBe(MessageSource::System)
        ->and(Message::query()->get()->toJson())->not->toContain($bot->token);
});

it('marks a user as blocked when Telegram refuses a send with 403 for that reason', function () {
    $bot = makeBot();
    $chat = 555011;
    FakeTelegram::install([]);
    Updates::deliver($bot, [Updates::message(61, $chat, 'مرحبا')]);

    FakeTelegram::install([FakeTelegram::error(403, 'Forbidden: bot was blocked by the user')]);

    $client = app(BotClientFactory::class)->make($bot->token, $bot->username, $bot);
    $refused = false;

    try {
        $client->sendMessage('مرحبا', chat_id: $chat);
    } catch (Throwable) {
        $refused = true;
    }

    expect($refused)->toBeTrue()
        ->and(conversationRecordOf($bot, $chat)?->status)->toBe(UserStatus::BlockedBot);
});
