<?php

use App\Enums\UserStatus;
use App\Exports\Exporter;
use App\Jobs\GenerateExport;
use App\Models\AuditLog;
use App\Models\Bot;
use App\Models\BotUser;
use App\Models\Chat;
use App\Models\Export;
use App\Models\Message;
use App\Models\Tag;
use App\Models\TelegramUser;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->actingAs(User::factory()->create());
    Storage::fake(Exporter::DISK);
});

/**
 * A user the bot has seen, with the given name and tags.
 *
 * @param  list<Tag>  $tags
 */
function growthExportUser(Bot $bot, int $telegramId, string $firstName, array $tags = []): BotUser
{
    $person = TelegramUser::query()->create(['telegram_id' => $telegramId, 'first_name' => $firstName, 'language_code' => 'ar']);

    $botUser = BotUser::query()->create([
        'bot_id' => $bot->id,
        'telegram_user_id' => $person->id,
        'status' => UserStatus::Active->value,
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

/**
 * Requests an export and builds it now, as the queue would.
 *
 * @param  array<string, mixed>  $filters
 */
function growthBuildExport(Bot $bot, string $kind, string $format, array $filters = []): Export
{
    $exporter = app(Exporter::class);
    $export = $exporter->request($kind, $format, $bot, $filters);

    (new GenerateExport($export->id))->handle($exporter);

    return $export->refresh();
}

it('exports users to CSV with a byte order mark, their tags and source, and escapes formula text', function () {
    $bot = makeBot();
    $vip = Tag::query()->create(['bot_id' => $bot->id, 'name' => 'vip', 'color' => 'gray']);
    growthExportUser($bot, 801, '=cmd', [$vip]);

    $export = growthBuildExport($bot, 'users', 'csv');
    $content = (string) Storage::disk(Exporter::DISK)->get((string) $export->file_path);

    expect($export->status)->toBe(Export::READY)
        ->and(str_starts_with($content, "\xEF\xBB\xBF"))->toBeTrue()
        ->and($content)->toContain('telegram_id')
        ->and($content)->toContain('vip')
        ->and($content)->toContain("'=cmd");
});

it('exports users to an Excel workbook', function () {
    $bot = makeBot();
    growthExportUser($bot, 802, 'Sara');

    $export = growthBuildExport($bot, 'users', 'xlsx');

    expect($export->status)->toBe(Export::READY)
        ->and(substr((string) Storage::disk(Exporter::DISK)->get((string) $export->file_path), 0, 2))->toBe('PK');
});

it('exports conversations within the dates given, for one user when asked', function () {
    $bot = makeBot();
    $chat = Chat::query()->create(['bot_id' => $bot->id, 'telegram_chat_id' => 803, 'type' => 'private']);
    $ali = TelegramUser::query()->create(['telegram_id' => 803, 'first_name' => 'Ali']);
    $other = TelegramUser::query()->create(['telegram_id' => 804, 'first_name' => 'Omar']);

    $messages = [
        [$ali, 'داخل الفترة', now()->subDays(5)],
        [$ali, 'خارج الفترة', now()->subDays(40)],
        [$other, 'لمستخدم آخر', now()->subDays(5)],
    ];

    foreach ($messages as [$user, $text, $at]) {
        $message = Message::query()->create([
            'bot_id' => $bot->id,
            'chat_id' => $chat->id,
            'telegram_user_id' => $user->id,
            'direction' => 'in',
            'type' => 'text',
            'text' => $text,
        ]);

        DB::table('messages')->where('id', $message->id)->update(['created_at' => $at]);
    }

    $from = now()->subDays(10)->toDateString();
    $until = now()->toDateString();

    $export = growthBuildExport($bot, 'conversations', 'csv', ['from' => $from, 'until' => $until, 'telegram_id' => 803]);
    $content = (string) Storage::disk(Exporter::DISK)->get((string) $export->file_path);

    expect($content)->toContain('داخل الفترة')
        ->and($content)->not->toContain('خارج الفترة')
        ->and($content)->not->toContain('لمستخدم آخر');
});

it('downloads a ready export for the signed-in owner, and refuses one that has expired', function () {
    $bot = makeBot();
    growthExportUser($bot, 805, 'Lina');
    $export = growthBuildExport($bot, 'users', 'csv');

    $this->get(route('exports.download', ['export' => $export]))->assertOk();

    $export->update(['expires_at' => now()->subMinute()]);

    $this->get(route('exports.download', ['export' => $export]))->assertNotFound();
});

it('deletes expired export files and their records with the prune command', function () {
    $bot = makeBot();
    growthExportUser($bot, 806, 'Hana');
    $export = growthBuildExport($bot, 'users', 'csv');
    $path = (string) $export->file_path;

    $export->update(['expires_at' => now()->subHour()]);

    expect(Artisan::call('exports:prune'))->toBe(0)
        ->and(Storage::disk(Exporter::DISK)->exists($path))->toBeFalse()
        ->and(Export::query()->whereKey($export->id)->exists())->toBeFalse();
});

it('audits each export request', function () {
    $bot = makeBot();

    growthBuildExport($bot, 'users', 'csv');

    expect(AuditLog::query()->where('action', 'export.created')->count())->toBe(1);
});
