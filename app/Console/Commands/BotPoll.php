<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Bot;
use App\Telegram\BotRuntime;
use App\Telegram\ResilientPolling;
use App\Telegram\TelegramApi;
use App\Telegram\TelegramApiException;
use Illuminate\Console\Command;

class BotPoll extends Command
{
    protected $signature = 'bot:poll {bot : The bot\'s @username or Telegram id}';

    protected $description = 'Receive a bot\'s updates by long polling instead of a webhook, for local development';

    public function handle(TelegramApi $api, BotRuntime $runtime): int
    {
        $only = (string) $this->argument('bot');

        $bot = Bot::query()
            ->where('username', ltrim($only, '@'))
            ->orWhere('telegram_id', $only)
            ->first();

        if ($bot === null) {
            $this->components->error('No bot matches '.$only.'.');

            return self::FAILURE;
        }

        $this->components->warn('Telegram delivers updates by webhook or by polling, not both. The webhook is removed now; run bot:sync to restore it.');

        try {
            $api->deleteWebhook($bot->token);
        } catch (TelegramApiException $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        $nutgram = $runtime->make($bot);
        $nutgram->setRunningMode(new ResilientPolling(
            report: function (string $line): void {
                $this->components->warn($line);
            },
            pause: static function (int $seconds): void {
                sleep($seconds);
            },
        ));

        $this->components->info('Polling. Press Ctrl+C to stop.');
        $nutgram->run();

        return self::SUCCESS;
    }
}
