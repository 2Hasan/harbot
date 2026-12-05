<?php

use App\Enums\UserStatus;
use App\Exports\Exporter;
use App\Filament\Resources\BotUsers\Pages\ListBotUsers;
use App\Models\AuditLog;
use App\Models\Bot;
use App\Models\BotUser;
use App\Models\Export;
use App\Models\StartLink;
use App\Models\Tag;
use App\Models\TelegramUser;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    $this->actingAs(User::factory()->create());
    Storage::fake(Exporter::DISK);
});

/**
 * A user the bot has seen, with the given status, tags, and source link.
 *
 * @param  list<Tag>  $tags
 */
function listedUser(Bot $bot, int $telegramId, string $firstName, UserStatus $status = UserStatus::Active, array $tags = [], ?StartLink $source = null): BotUser
{
    $person = TelegramUser::query()->create(['telegram_id' => $telegramId, 'first_name' => $firstName, 'language_code' => 'ar']);

    $botUser = BotUser::query()->create([
        'bot_id' => $bot->id,
        'telegram_user_id' => $person->id,
        'source_link_id' => $source?->id,
        'status' => $status->value,
        'first_seen_at' => now()->subDays(3),
        'last_seen_at' => now(),
        'message_count' => 2,
        'rate_limited_count' => 0,
    ]);

    foreach ($tags as $tag) {
        DB::table('bot_user_tag')->insert(['bot_id' => $bot->id, 'telegram_user_id' => $person->id, 'tag_id' => $tag->id]);
    }

    return $botUser;
}

it('lists the users of every bot, with the bot each one talks to', function () {
    $first = makeBot(['name' => 'بوت الأول']);
    $second = makeBot(['name' => 'بوت الثاني']);
    $inFirst = listedUser($first, 910001, 'ليلى');
    $inSecond = listedUser($second, 910002, 'سالم');

    Livewire::test(ListBotUsers::class)
        ->assertSuccessful()
        ->assertCanSeeTableRecords([$inFirst, $inSecond])
        ->assertSee('بوت الأول')
        ->assertSee('بوت الثاني');
});

it('filters the users by bot', function () {
    $first = makeBot();
    $second = makeBot();
    $inFirst = listedUser($first, 910003, 'ليلى');
    $inSecond = listedUser($second, 910004, 'سالم');

    Livewire::test(ListBotUsers::class)
        ->filterTable('bot_id', $first->id)
        ->assertCanSeeTableRecords([$inFirst])
        ->assertCanNotSeeTableRecords([$inSecond]);
});

it('filters the users by a tag, and the tags of two bots stay apart', function () {
    $first = makeBot();
    $second = makeBot();
    $vipFirst = Tag::query()->create(['bot_id' => $first->id, 'name' => 'vip', 'color' => 'gray']);
    $vipSecond = Tag::query()->create(['bot_id' => $second->id, 'name' => 'vip', 'color' => 'gray']);
    $taggedInFirst = listedUser($first, 910005, 'ليلى', tags: [$vipFirst]);
    $untagged = listedUser($first, 910006, 'سالم');
    $taggedInSecond = listedUser($second, 910007, 'نورة', tags: [$vipSecond]);

    Livewire::test(ListBotUsers::class)
        ->filterTable('tag', $vipSecond->id)
        ->assertCanSeeTableRecords([$taggedInSecond])
        ->assertCanNotSeeTableRecords([$taggedInFirst, $untagged]);
});

it('filters the users by status', function () {
    $bot = makeBot();
    $active = listedUser($bot, 910008, 'ليلى');
    $banned = listedUser($bot, 910009, 'سالم', UserStatus::Banned);

    Livewire::test(ListBotUsers::class)
        ->filterTable('status', UserStatus::Banned->value)
        ->assertCanSeeTableRecords([$banned])
        ->assertCanNotSeeTableRecords([$active]);
});

it('filters the users by the tracking link they came through, and shows that link', function () {
    $bot = makeBot();
    $link = StartLink::query()->create(['bot_id' => $bot->id, 'name' => 'حملة الصيف', 'payload' => 'src_summer']);
    $fromLink = listedUser($bot, 910010, 'ليلى', source: $link);
    $direct = listedUser($bot, 910011, 'سالم');

    Livewire::test(ListBotUsers::class)
        ->assertSee('حملة الصيف')
        ->filterTable('source_link_id', $link->id)
        ->assertCanSeeTableRecords([$fromLink])
        ->assertCanNotSeeTableRecords([$direct]);
});

it('finds a user by name across every bot', function () {
    $first = makeBot();
    $second = makeBot();
    $target = listedUser($second, 910012, 'Nourah');
    $other = listedUser($first, 910013, 'Salem');

    Livewire::test(ListBotUsers::class)
        ->searchTable('Nourah')
        ->assertCanSeeTableRecords([$target])
        ->assertCanNotSeeTableRecords([$other]);
});

it('queues an export of one bot\'s users, and audits it', function () {
    $bot = makeBot();
    listedUser($bot, 910014, 'ليلى');

    Livewire::test(ListBotUsers::class)
        ->callAction('export', data: ['bot_id' => $bot->id, 'format' => 'csv'])
        ->assertHasNoActionErrors();

    $export = Export::query()->firstOrFail();

    expect($export->kind)->toBe(Exporter::KIND_USERS)
        ->and($export->bot_id)->toBe($bot->id)
        ->and(AuditLog::query()->where('action', 'export.created')->exists())->toBeTrue();
});
