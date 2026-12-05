<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\BotStatus;
use App\Models\Bot;
use App\Operations\WebhookMonitor;
use Illuminate\Console\Command;

/**
 * Checks the webhook of every active bot. Scheduled every five minutes (§6). Existing bot:sync sets webhooks and does not check them.
 */
class CheckWebhooks extends Command
{
    protected $signature = 'bot:check-webhooks';

    protected $description = 'Check the webhook of every active bot, and alert on errors and a growing queue';

    public function handle(WebhookMonitor $monitor): int
    {
        foreach (Bot::query()->where('status', BotStatus::Active)->get() as $bot) {
            $monitor->check($bot);
        }

        return self::SUCCESS;
    }
}
