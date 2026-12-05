<?php

use App\Broadcasts\Audience;
use App\Broadcasts\AudienceFilters;
use App\Broadcasts\BroadcastContent;
use App\Enums\BroadcastStatus;
use App\Enums\RecipientStatus;
use App\Enums\UserStatus;
use App\Models\Bot;
use App\Models\BotUser;
use App\Models\Broadcast;
use App\Models\BroadcastRecipient;
use App\Models\Chat;
use App\Models\Tag;
use App\Models\TelegramUser;
use GuzzleHttp\Psr7\Response;
use Illuminate\Support\Facades\DB;
use Tests\Support\FakeTelegram;

/**
 * A user the bot has seen. By default they are active, with a private chat with the bot.
 *
 * @param  array{status?: UserStatus, last_seen?: DateTimeInterface, language?: string|null, group?: bool, tags?: list<Tag>}  $options
 */
function bcMember(Bot $bot, array $options = []): TelegramUser
{
    $user = TelegramUser::query()->create([
        'telegram_id' => random_int(100_000_000, 999_999_999),
        'first_name' => 'عضو',
        'language_code' => array_key_exists('language', $options) ? $options['language'] : 'ar',
    ]);

    BotUser::query()->create([
        'bot_id' => $bot->id,
        'telegram_user_id' => $user->id,
        'status' => $options['status'] ?? UserStatus::Active,
        'first_seen_at' => now(),
        'last_seen_at' => $options['last_seen'] ?? now(),
        'message_count' => 1,
        'rate_limited_count' => 0,
    ]);

    Chat::query()->create([
        'bot_id' => $bot->id,
        'telegram_chat_id' => $user->telegram_id,
        'type' => ($options['group'] ?? false) ? 'group' : 'private',
    ]);

    foreach ($options['tags'] ?? [] as $tag) {
        DB::table('bot_user_tag')->insert([
            'bot_id' => $bot->id,
            'telegram_user_id' => $user->id,
            'tag_id' => $tag->id,
        ]);
    }

    return $user;
}

/**
 * A draft broadcast with a short text, and the given filters.
 */
function bcBroadcast(Bot $bot, ?AudienceFilters $filters = null, BroadcastStatus $status = BroadcastStatus::Draft): Broadcast
{
    return Broadcast::query()->create([
        'bot_id' => $bot->id,
        'content' => (new BroadcastContent('مرحبًا بكم', null, null, []))->toArray(),
        'filters' => ($filters ?? new AudienceFilters(null, null, [], []))->toArray(),
        'status' => $status,
    ]);
}

/**
 * The answer Telegram gives to a message sent to a private chat.
 */
function bcAnswer(int $chatId, int $messageId): Response
{
    return FakeTelegram::ok([
        'message_id' => $messageId,
        'date' => 1765000000,
        'chat' => ['id' => $chatId, 'type' => 'private', 'first_name' => 'عضو'],
        'text' => 'ok',
    ]);
}

it('reaches only active users who have a private chat with the bot', function () {
    $bot = makeBot();
    bcMember($bot);
    bcMember($bot, ['status' => UserStatus::BlockedBot]);
    bcMember($bot, ['status' => UserStatus::Banned]);
    bcMember($bot, ['group' => true]);

    expect(app(Audience::class)->count($bot, new AudienceFilters(null, null, [], [])))->toBe(1);
});

it('keeps the users of another bot out of the audience', function () {
    $bot = makeBot();
    $other = makeBot();
    bcMember($other);

    expect(app(Audience::class)->count($bot, new AudienceFilters(null, null, [], [])))->toBe(0);
});

it('filters by when the user was last seen, and by language in any letter case', function () {
    $bot = makeBot();
    bcMember($bot, ['last_seen' => now()->subDays(40)]);
    bcMember($bot, ['last_seen' => now()->subDay(), 'language' => 'EN']);
    bcMember($bot, ['last_seen' => now()->subDay(), 'language' => 'ar']);

    $audience = app(Audience::class);

    expect($audience->count($bot, new AudienceFilters(30, null, [], [])))->toBe(2)
        ->and($audience->count($bot, new AudienceFilters(null, 'en', [], [])))->toBe(1)
        ->and($audience->count($bot, new AudienceFilters(7, 'ar', [], [])))->toBe(1);
});

it('includes users with any included tag, and drops users with an excluded tag', function () {
    $bot = makeBot();
    $vip = Tag::query()->create(['bot_id' => $bot->id, 'name' => 'vip', 'color' => 'gray']);
    $trial = Tag::query()->create(['bot_id' => $bot->id, 'name' => 'trial', 'color' => 'gray']);

    bcMember($bot, ['tags' => [$vip]]);
    bcMember($bot, ['tags' => [$trial]]);
    bcMember($bot, ['tags' => [$vip, $trial]]);
    bcMember($bot);

    $audience = app(Audience::class);

    expect($audience->count($bot, new AudienceFilters(null, null, [$vip->id, $trial->id], [])))->toBe(3)
        ->and($audience->count($bot, new AudienceFilters(null, null, [], [$trial->id])))->toBe(2);
});

it('copies the audience when sending starts, so a later change does not reach a running broadcast', function () {
    $bot = makeBot();
    bcMember($bot);
    $broadcast = bcBroadcast($bot, status: BroadcastStatus::Sending);

    expect(app(Audience::class)->freeze($broadcast))->toBe(1);

    bcMember($bot);

    expect(BroadcastRecipient::query()->where('broadcast_id', $broadcast->id)->count())->toBe(1)
        ->and(BroadcastRecipient::query()->where('broadcast_id', $broadcast->id)->value('status'))->toBe(RecipientStatus::Pending);
});
