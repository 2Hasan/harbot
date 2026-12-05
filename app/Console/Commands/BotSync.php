<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Bots\BotManager;
use App\Enums\BotStatus;
use App\Models\Bot;
use App\Telegram\TelegramApiException;
use Illuminate\Console\Command;

class BotSync extends Command
{
    protected $signature = 'bot:sync {--bot= : Only this bot, by @username or Telegram id}';

    protected $description = 'Set the webhook and the commands again for every active bot';

    public function handle(BotManager $bots): int
    {
        $query = Bot::query()->where('status', BotStatus::Active);

        $only = $this->option('bot');

        if (is_string($only) && $only !== '') {
            $query->where(function ($query) use ($only): void {
                $query->where('username', ltrim($only, '@'))
                    ->orWhere('telegram_id', $only);
            });
        }

        $failed = 0;

        foreach ($query->get() as $bot) {
            $label = $bot->username !== null ? '@'.$bot->username : (string) $bot->telegram_id;

            try {
                $bots->syncWebhook($bot);
                $this->components->info('Synced '.$label);
            } catch (TelegramApiException $e) {
                $failed++;
                $this->components->error('Could not sync '.$label.': '.$e->getMessage());
            }
        }

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
