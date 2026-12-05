<?php

use App\Conversations\UserModeration;
use App\Enums\MessageDirection;
use App\Enums\MessageSource;
use App\Enums\UserStatus;
use App\Filament\Resources\Bots\Pages\ViewBot;
use App\Filament\Resources\Bots\Pages\ViewBotUser;
use App\Filament\Resources\Bots\RelationManagers\UsersRelationManager;
use App\Models\Bot;
use App\Models\BotUser;
use App\Models\Message;
use App\Models\Tag;
use App\Models\TelegramUser;
use App\Models\User;
use Livewire\Livewire;
use Tests\Support\FakeTelegram;
use Tests\Support\Updates;

/**
 * Someone has written to the bot, so the bot knows them. Returns the bot's record of them.
 */
function panelUserWrites(Bot $bot, int $chatId, string $text): BotUser
{
    Updates::deliver($bot, [Updates::message(random_int(1, 1_000_000), $chatId, $text)]);

    return BotUser::query()
        ->where('bot_id', $bot->id)
        ->whereIn('telegram_user_id', TelegramUser::query()->select('id')->where('telegram_id', $chatId))
        ->firstOrFail();
}

beforeEach(function () {
    $this->actingAs(User::factory()->create());
});

it('lists the bot\'s users, with their status and tags', function () {
    $bot = makeBot();
    FakeTelegram::install([]);
    panelUserWrites($bot, 800001, 'مرحبا');
    $tag = Tag::query()->create(['bot_id' => $bot->id, 'name' => 'عميل مهم', 'color' => '#6B7280']);

    $user = panelUserWrites($bot, 800002, 'أهلا');
    app(UserModeration::class)->setTags($user, [$tag->id]);

    Livewire::test(UsersRelationManager::class, [
        'ownerRecord' => $bot,
        'pageClass' => ViewBot::class,
    ])
        ->assertSuccessful()
        ->assertSee('عميل مهم')
        ->assertSee(UserStatus::Active->label());
});

it('finds a user on the bot by name', function () {
    $bot = makeBot();
    FakeTelegram::install([]);
    panelUserWrites($bot, 800003, 'مرحبا');

    Livewire::test(UsersRelationManager::class, [
        'ownerRecord' => $bot,
        'pageClass' => ViewBot::class,
    ])
        ->searchTable('Ali')
        ->assertCanSeeTableRecords(BotUser::query()->where('bot_id', $bot->id)->get())
        ->searchTable('نص غير موجود')
        ->assertCanNotSeeTableRecords(BotUser::query()->where('bot_id', $bot->id)->get());
});

it('shows a user\'s conversation on their page, with the newest message last', function () {
    $bot = makeBot();
    FakeTelegram::install([]);
    $user = panelUserWrites($bot, 800004, 'الرسالة الأولى');
    panelUserWrites($bot, 800004, 'الرسالة الثانية');

    Livewire::test(ViewBotUser::class, ['record' => $bot->getKey(), 'user' => $user->getKey()])
        ->assertSuccessful()
        ->assertSee('الرسالة الأولى')
        ->assertSee('الرسالة الثانية');
});

it('bans a user, and lifts the ban', function () {
    $bot = makeBot();
    FakeTelegram::install([]);
    $user = panelUserWrites($bot, 800005, 'مرحبا');

    Livewire::test(ViewBotUser::class, ['record' => $bot->getKey(), 'user' => $user->getKey()])
        ->callAction('ban')
        ->assertHasNoActionErrors();

    expect($user->refresh()->status)->toBe(UserStatus::Banned);

    Livewire::test(ViewBotUser::class, ['record' => $bot->getKey(), 'user' => $user->getKey()])
        ->callAction('unban')
        ->assertHasNoActionErrors();

    expect($user->refresh()->status)->toBe(UserStatus::Active);
});

it('sends a reply from the panel, and records it as sent from the panel', function () {
    $bot = makeBot();
    FakeTelegram::install([]);
    $user = panelUserWrites($bot, 800006, 'مرحبا');

    $fake = FakeTelegram::install([FakeTelegram::ok([
        'message_id' => 70,
        'date' => 1765000000,
        'chat' => ['id' => 800006, 'type' => 'private', 'first_name' => 'Ali'],
        'text' => 'رد من اللوحة',
    ])]);

    Livewire::test(ViewBotUser::class, ['record' => $bot->getKey(), 'user' => $user->getKey()])
        ->callAction('reply', data: ['text' => 'رد من اللوحة'])
        ->assertHasNoActionErrors();

    $outgoing = Message::query()
        ->where('bot_id', $bot->id)
        ->where('direction', MessageDirection::Out->value)
        ->firstOrFail();

    expect($fake->sentTexts())->toBe(['رد من اللوحة'])
        ->and($outgoing->source)->toBe(MessageSource::Panel)
        ->and($outgoing->text)->toBe('رد من اللوحة');
});

it('marks the user as blocked when a panel reply is refused for that reason', function () {
    $bot = makeBot();
    FakeTelegram::install([]);
    $user = panelUserWrites($bot, 800007, 'مرحبا');

    FakeTelegram::install([FakeTelegram::error(403, 'Forbidden: bot was blocked by the user')]);

    Livewire::test(ViewBotUser::class, ['record' => $bot->getKey(), 'user' => $user->getKey()])
        ->callAction('reply', data: ['text' => 'هل تسمعني؟'])
        ->assertHasNoActionErrors();

    expect($user->refresh()->status)->toBe(UserStatus::BlockedBot);
});

it('sets a user\'s tags, and ignores a tag of another bot', function () {
    $bot = makeBot();
    $other = makeBot();
    FakeTelegram::install([]);
    $user = panelUserWrites($bot, 800008, 'مرحبا');

    $own = Tag::query()->create(['bot_id' => $bot->id, 'name' => 'جديد', 'color' => '#6B7280']);
    $foreign = Tag::query()->create(['bot_id' => $other->id, 'name' => 'غريب', 'color' => '#6B7280']);

    // The form offers only this bot's tags, so the panel refuses a foreign one.
    Livewire::test(ViewBotUser::class, ['record' => $bot->getKey(), 'user' => $user->getKey()])
        ->callAction('tags', data: ['tags' => [$own->id]])
        ->assertHasNoActionErrors();

    // The service keeps only this bot's tags, even when it is given a foreign one.
    app(UserModeration::class)->setTags($user, [$own->id, $foreign->id]);

    $names = app(UserModeration::class)->tagsOf($user)->pluck('name')->all();

    expect($names)->toBe(['جديد']);
});
