<?php

use App\Conversations\ArabicText;
use App\Enums\MessageDirection;
use App\Enums\MessageType;
use App\Models\Bot;
use App\Models\Chat;
use App\Models\Message;

/**
 * A stored message in a private chat, with its searchable text the way the recorder writes it.
 */
function storedMessage(Bot $bot, int $chatId, string $text): Message
{
    $chat = Chat::query()->firstOrCreate(
        ['bot_id' => $bot->id, 'telegram_chat_id' => $chatId],
        ['type' => 'private'],
    );

    return Message::query()->create([
        'bot_id' => $bot->id,
        'chat_id' => $chat->id,
        'direction' => MessageDirection::In->value,
        'type' => MessageType::Text->value,
        'text' => $text,
        'search_text' => ArabicText::normalize($text),
    ]);
}

it('finds a message whatever the spelling of its Arabic words', function () {
    $bot = makeBot();
    storedMessage($bot, 700001, 'أَهْلًا بِكُم في مَدْرَسَة ٢٠٢٦');

    expect(Message::query()->matching('اهلا')->count())->toBe(1)
        ->and(Message::query()->matching('مدرسه')->count())->toBe(1)
        ->and(Message::query()->matching('مدرسة')->count())->toBe(1)
        ->and(Message::query()->matching('2026')->count())->toBe(1)
        ->and(Message::query()->matching('٢٠٢٦')->count())->toBe(1);
});

it('matches a word typed only partly', function () {
    $bot = makeBot();
    storedMessage($bot, 700002, 'أهلاً بك');

    expect(Message::query()->matching('ب')->count())->toBe(1)
        ->and(Message::query()->matching('اهل')->count())->toBe(1);
});

it('requires every word of the term to match', function () {
    $bot = makeBot();
    storedMessage($bot, 700003, 'أهلاً بك في مدرسة الحي');

    expect(Message::query()->matching('اهلا مدرسه')->count())->toBe(1)
        ->and(Message::query()->matching('اهلا مستشفى')->count())->toBe(0);
});

it('returns nothing for a term with no word in it, and never runs it as SQL', function () {
    $bot = makeBot();
    storedMessage($bot, 700004, 'مرحبا');

    expect(Message::query()->matching('!!!')->count())->toBe(0)
        ->and(Message::query()->matching("' OR 1=1 --")->count())->toBe(0);
});
