<?php

use App\Models\Bot;
use App\Models\BotUser;
use App\Models\Chat;
use App\Models\Message;
use App\Models\TelegramUser;
use App\Models\UpdateLog;
use App\Stats\StatsRollup;
use App\Stats\StatsSeries;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * One update log row at a given time, for the statistics tests.
 *
 * @param  array<string, mixed>  $attributes
 */
function statsLog(Bot $bot, array $attributes, CarbonImmutable $at): void
{
    UpdateLog::query()->create(array_merge([
        'bot_id' => $bot->id,
        'result' => 'handled',
        'duration_ms' => 10,
        'created_at' => $at,
    ], $attributes));
}

it('rolls a day up into command figures and bot figures', function () {
    $bot = makeBot();
    $day = CarbonImmutable::now('Asia/Bahrain')->subDay()->startOfDay();
    $at = $day->addHours(10)->utc();

    foreach ([10, 20, 30] as $ms) {
        statsLog($bot, ['plugin_slug' => 'example', 'command' => '/ping', 'duration_ms' => $ms], $at);
    }

    statsLog($bot, ['plugin_slug' => 'example', 'command' => '/ping', 'result' => 'failed', 'duration_ms' => 40], $at);
    statsLog($bot, ['result' => 'unhandled'], $at);

    $chat = Chat::query()->create(['bot_id' => $bot->id, 'telegram_chat_id' => 700, 'type' => 'private']);
    $ali = TelegramUser::query()->create(['telegram_id' => 701, 'first_name' => 'Ali']);
    $sara = TelegramUser::query()->create(['telegram_id' => 702, 'first_name' => 'Sara']);

    foreach ([$ali, $ali, $sara] as $user) {
        $message = Message::query()->create([
            'bot_id' => $bot->id,
            'chat_id' => $chat->id,
            'telegram_user_id' => $user->id,
            'direction' => 'in',
            'type' => 'text',
            'text' => 'رسالة',
        ]);

        DB::table('messages')->where('id', $message->id)->update(['created_at' => $at]);
    }

    $reply = Message::query()->create([
        'bot_id' => $bot->id,
        'chat_id' => $chat->id,
        'telegram_user_id' => $ali->id,
        'direction' => 'out',
        'type' => 'text',
        'text' => 'رد',
    ]);

    DB::table('messages')->where('id', $reply->id)->update(['created_at' => $at]);

    BotUser::query()->create([
        'bot_id' => $bot->id,
        'telegram_user_id' => $ali->id,
        'status' => 'active',
        'first_seen_at' => $at,
        'last_seen_at' => $at,
        'message_count' => 2,
        'rate_limited_count' => 0,
    ]);

    app(StatsRollup::class)->store($day);

    $command = DB::table('command_stats_daily')->where('bot_id', $bot->id)->sole();

    expect($command->executions)->toBe(4)
        ->and($command->errors)->toBe(1)
        ->and($command->avg_ms)->toBe(25)
        ->and($command->p95_ms)->toBeBetween(30, 40);

    $figures = DB::table('bot_stats_daily')->where('bot_id', $bot->id)->sole();

    expect($figures->incoming)->toBe(3)
        ->and($figures->outgoing)->toBe(1)
        ->and($figures->active_users)->toBe(2)
        ->and($figures->new_users)->toBe(1);
});

it('rebuilds a day without changing it when it runs again', function () {
    $bot = makeBot();
    $day = CarbonImmutable::now('Asia/Bahrain')->subDay()->startOfDay();
    statsLog($bot, ['plugin_slug' => 'example', 'command' => '/ping'], $day->addHour()->utc());

    $rollup = app(StatsRollup::class);
    $rollup->store($day);
    $rollup->store($day);

    expect(DB::table('command_stats_daily')->where('bot_id', $bot->id)->count())->toBe(1)
        ->and(DB::table('command_stats_daily')->where('bot_id', $bot->id)->value('executions'))->toBe(1);
});

it('shows the last days of a bot, with today counted from the data as it is now', function () {
    $bot = makeBot();
    statsLog($bot, ['plugin_slug' => 'example', 'command' => '/ping', 'duration_ms' => 5], CarbonImmutable::now());

    $series = app(StatsSeries::class)->bot($bot, 7);

    expect($series['labels'])->toHaveCount(7)
        ->and($series['executions'][6])->toBe(1)
        ->and(array_sum($series['executions']))->toBe(1);
});
