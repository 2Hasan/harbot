<?php

use App\Conversations\UserTags;
use App\Enums\UserStatus;
use App\Models\Bot;
use App\Models\BotUser;
use App\Models\Tag;
use App\Models\TelegramUser;
use Illuminate\Support\Facades\DB;

/**
 * A user the bot has seen, with no tags yet.
 */
function growthTagUser(Bot $bot, int $telegramId): void
{
    $person = TelegramUser::query()->create(['telegram_id' => $telegramId, 'first_name' => 'Ali']);

    BotUser::query()->create([
        'bot_id' => $bot->id,
        'telegram_user_id' => $person->id,
        'status' => UserStatus::Active->value,
        'first_seen_at' => now(),
        'last_seen_at' => now(),
        'message_count' => 0,
        'rate_limited_count' => 0,
    ]);
}

it('adds a tag to a user, creating a new tag with the neutral color', function () {
    $bot = makeBot();
    growthTagUser($bot, 920);

    expect(app(UserTags::class)->add($bot, 920, 'vip'))->toBeTrue()
        ->and(Tag::query()->where('bot_id', $bot->id)->where('name', 'vip')->value('color'))->toBe('gray')
        ->and(DB::table('bot_user_tag')->where('bot_id', $bot->id)->count())->toBe(1);
});

it('does not duplicate a tag the user already has', function () {
    $bot = makeBot();
    growthTagUser($bot, 921);

    app(UserTags::class)->add($bot, 921, 'vip');
    app(UserTags::class)->add($bot, 921, 'vip');

    expect(DB::table('bot_user_tag')->where('bot_id', $bot->id)->count())->toBe(1);
});

it('removes a tag from a user', function () {
    $bot = makeBot();
    growthTagUser($bot, 922);
    app(UserTags::class)->add($bot, 922, 'trial');

    expect(app(UserTags::class)->remove($bot, 922, 'trial'))->toBeTrue()
        ->and(DB::table('bot_user_tag')->where('bot_id', $bot->id)->count())->toBe(0);
});

it('refuses an empty tag name, and a user the bot has never seen', function () {
    $bot = makeBot();
    growthTagUser($bot, 923);

    expect(app(UserTags::class)->add($bot, 923, '   '))->toBeFalse()
        ->and(app(UserTags::class)->add($bot, 999999, 'vip'))->toBeFalse();
});
