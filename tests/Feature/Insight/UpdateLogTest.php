<?php

use App\Enums\UpdateResult;
use App\Enums\UserStatus;
use App\Models\BotUser;
use App\Models\TelegramUser;
use App\Models\UpdateLog;
use App\Telegram\Updates\UpdateLogger;
use GuzzleHttp\Psr7\Response;
use Illuminate\Support\Facades\Artisan;
use Tests\Support\FakeTelegram;
use Tests\Support\Updates;

/**
 * The answer Telegram gives to a message sent to a private chat.
 */
function insightSent(int $chatId, int $messageId, string $text): Response
{
    return FakeTelegram::ok([
        'message_id' => $messageId,
        'date' => 1765000000,
        'chat' => ['id' => $chatId, 'type' => 'private', 'first_name' => 'Ali'],
        'text' => $text,
    ]);
}

it('logs a handled command with its plugin, its command, and how long it took', function () {
    usePlugins(['example']);
    $bot = makeBot();
    enablePlugin($bot, 'example');
    FakeTelegram::install([insightSent(601, 1, 'pong')]);

    Updates::deliver($bot, [Updates::message(1, 601, '/ping')]);

    $log = UpdateLog::query()->where('bot_id', $bot->id)->sole();

    expect($log->result)->toBe(UpdateResult::Handled)
        ->and($log->plugin_slug)->toBe('example')
        ->and($log->command)->toBe('/ping')
        ->and($log->telegram_chat_id)->toBe(601)
        ->and($log->duration_ms)->toBeGreaterThanOrEqual(0);
});

it('logs a failed plugin call with its error, and never with the token', function () {
    usePlugins(['ftboom']);
    $bot = makeBot();
    enablePlugin($bot, 'ftboom', freeText: true);
    FakeTelegram::install([]);

    Updates::deliver($bot, [Updates::message(2, 602, 'مرحبا')]);

    $log = UpdateLog::query()->where('bot_id', $bot->id)->sole();

    expect($log->result)->toBe(UpdateResult::Failed)
        ->and($log->plugin_slug)->toBe('ftboom')
        ->and($log->error_class)->toBe(RuntimeException::class)
        ->and($log->error_message)->toBe('boom')
        ->and($log->trace)->not->toContain($bot->token);
});

it('logs a message no plugin takes as unhandled', function () {
    $bot = makeBot();
    FakeTelegram::install([]);

    Updates::deliver($bot, [Updates::message(3, 603, 'مرحبا')]);

    expect(UpdateLog::query()->where('bot_id', $bot->id)->sole()->result)->toBe(UpdateResult::Unhandled);
});

it('logs an update from a banned user as skipped, with the reason', function () {
    $bot = makeBot();
    FakeTelegram::install([]);
    Updates::deliver($bot, [Updates::message(4, 604, 'مرحبا')]);

    BotUser::query()
        ->where('bot_id', $bot->id)
        ->whereIn('telegram_user_id', TelegramUser::query()->select('id')->where('telegram_id', 604))
        ->update(['status' => UserStatus::Banned->value]);

    Updates::deliver($bot, [Updates::message(5, 604, 'مرحبا مرة أخرى')]);

    $skipped = UpdateLog::query()->where('result', UpdateResult::Skipped->value)->sole();

    expect($skipped->note)->toBe('banned')
        ->and(UpdateLog::query()->where('bot_id', $bot->id)->count())->toBe(2);
});

it('names a command without its bot mention or its arguments', function () {
    expect(UpdateLogger::commandOf(['message' => ['text' => '/PING@harbot_bot extra']]))->toBe('/ping')
        ->and(UpdateLogger::commandOf(['message' => ['text' => 'مرحبا']]))->toBe('(text)')
        ->and(UpdateLogger::commandOf(['callback_query' => []]))->toBe('(button)')
        ->and(UpdateLogger::commandOf(['my_chat_member' => []]))->toBe('(event)');
});

it('prunes logs older than the retention period', function () {
    $bot = makeBot();
    UpdateLog::query()->create(['bot_id' => $bot->id, 'result' => 'unhandled', 'duration_ms' => 1, 'created_at' => now()->subDays(31)]);
    UpdateLog::query()->create(['bot_id' => $bot->id, 'result' => 'unhandled', 'duration_ms' => 1, 'created_at' => now()->subDays(2)]);

    expect(Artisan::call('model:prune', ['--model' => [UpdateLog::class]]))->toBe(0);

    expect(UpdateLog::query()->count())->toBe(1);
});
