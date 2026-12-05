<?php

use App\Enums\UserStatus;
use App\Filament\Resources\Bots\Pages\ViewBot;
use App\Filament\Resources\Bots\RelationManagers\StartLinksRelationManager;
use App\Models\Bot;
use App\Models\BotUser;
use App\Models\StartLink;
use App\Models\TelegramUser;
use App\Models\User;
use App\Telegram\StartLinks;
use GuzzleHttp\Psr7\Response;
use Livewire\Livewire;
use Tests\Support\FakeTelegram;
use Tests\Support\Updates;

beforeEach(function () {
    $this->actingAs(User::factory()->create());
});

/**
 * The answer Telegram gives to the welcome message in a private chat.
 */
function growthWelcome(int $chatId, int $messageId): Response
{
    return FakeTelegram::ok([
        'message_id' => $messageId,
        'date' => 1765000000,
        'chat' => ['id' => $chatId, 'type' => 'private', 'first_name' => 'Ali'],
        'text' => 'ok',
    ]);
}

/**
 * The link a bot's user came in through, or null when the user has no source.
 */
function growthSourceOf(Bot $bot, int $telegramId): ?int
{
    $source = BotUser::query()
        ->where('bot_id', $bot->id)
        ->whereIn('telegram_user_id', TelegramUser::query()->select('id')->where('telegram_id', $telegramId))
        ->value('source_link_id');

    return is_numeric($source) ? (int) $source : null;
}

it('keeps the link a new user came in through as their source', function () {
    $bot = makeBot();
    $link = app(StartLinks::class)->create($bot, 'إنستغرام');
    FakeTelegram::install([growthWelcome(710, 1)]);

    Updates::deliver($bot, [Updates::message(1, 710, '/start '.$link->payload)]);

    expect(growthSourceOf($bot, 710))->toBe($link->id);
});

it('never replaces a source with a link opened later', function () {
    $bot = makeBot();
    $first = app(StartLinks::class)->create($bot, 'الأول');
    $second = app(StartLinks::class)->create($bot, 'الثاني');
    FakeTelegram::install([growthWelcome(711, 1), growthWelcome(711, 2)]);

    Updates::deliver($bot, [Updates::message(2, 711, '/start '.$first->payload)]);
    Updates::deliver($bot, [Updates::message(3, 711, '/start '.$second->payload)]);

    expect(growthSourceOf($bot, 711))->toBe($first->id);
});

it('sends the welcome and records no source for a link the bot does not have', function () {
    $bot = makeBot();
    $fake = FakeTelegram::install([growthWelcome(712, 1)]);

    Updates::deliver($bot, [Updates::message(4, 712, '/start src_unknown1')]);

    expect($fake->sentTexts())->toHaveCount(1)
        ->and(growthSourceOf($bot, 712))->toBeNull();
});

it('accepts only the payloads Telegram allows for a tracking link', function () {
    expect(StartLinks::isTrackingPayload('src_abc-123_X'))->toBeTrue()
        ->and(StartLinks::isTrackingPayload('src_'))->toBeFalse()
        ->and(StartLinks::isTrackingPayload('src_has space'))->toBeFalse()
        ->and(StartLinks::isTrackingPayload('plugin_x'))->toBeFalse()
        ->and(StartLinks::isTrackingPayload('src_'.str_repeat('a', 61)))->toBeFalse();
});

it('creates links with valid, distinct payloads', function () {
    $bot = makeBot();
    $links = collect(range(1, 3))->map(fn (int $n): StartLink => app(StartLinks::class)->create($bot, 'رابط '.$n));

    expect($links->pluck('payload')->unique())->toHaveCount(3)
        ->and($links->every(fn (StartLink $link): bool => StartLinks::isTrackingPayload($link->payload)))->toBeTrue();
});

it('counts the users of each link, and those still active after 7 and 30 days', function () {
    $bot = makeBot(['username' => 'harbot_growth']);
    $link = app(StartLinks::class)->create($bot, 'إنستغرام');

    // Seen ten days ago, and again yesterday: still active after seven days.
    BotUser::query()->create([
        'bot_id' => $bot->id,
        'telegram_user_id' => TelegramUser::query()->create(['telegram_id' => 720, 'first_name' => 'A'])->id,
        'source_link_id' => $link->id,
        'status' => UserStatus::Active->value,
        'first_seen_at' => now()->subDays(10),
        'last_seen_at' => now()->subDay(),
        'message_count' => 1,
        'rate_limited_count' => 0,
    ]);

    // Seen ten days ago and not since: gone before seven days.
    BotUser::query()->create([
        'bot_id' => $bot->id,
        'telegram_user_id' => TelegramUser::query()->create(['telegram_id' => 721, 'first_name' => 'B'])->id,
        'source_link_id' => $link->id,
        'status' => UserStatus::Active->value,
        'first_seen_at' => now()->subDays(10),
        'last_seen_at' => now()->subDays(9),
        'message_count' => 1,
        'rate_limited_count' => 0,
    ]);

    // Joined forty days ago, seen five days ago: still active after thirty days.
    BotUser::query()->create([
        'bot_id' => $bot->id,
        'telegram_user_id' => TelegramUser::query()->create(['telegram_id' => 722, 'first_name' => 'C'])->id,
        'source_link_id' => $link->id,
        'status' => UserStatus::Active->value,
        'first_seen_at' => now()->subDays(40),
        'last_seen_at' => now()->subDays(5),
        'message_count' => 1,
        'rate_limited_count' => 0,
    ]);

    Livewire::test(StartLinksRelationManager::class, ['ownerRecord' => $bot, 'pageClass' => ViewBot::class])
        ->assertCanSeeTableRecords([$link])
        ->assertTableColumnStateSet('new_users', 3, record: $link)
        ->assertTableColumnStateSet('active_7_users', 2, record: $link)
        ->assertTableColumnStateSet('active_30_users', 1, record: $link);
});
