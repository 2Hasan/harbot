<?php

namespace Plugins\Tboom;

use App\Plugins\Contracts\BotPlugin;
use App\Plugins\Contracts\HasScheduledTasks;
use App\Plugins\PluginContext;
use RuntimeException;
use SergiX44\Nutgram\Nutgram;

/**
 * A fixture: one scheduled task that always fails, so the tests can check how a failed run is recorded and alerted.
 */
final class TboomPlugin implements BotPlugin, HasScheduledTasks
{
    public function commands(): array
    {
        return [];
    }

    public function register(Nutgram $bot, PluginContext $context): void {}

    public function tasks(): array
    {
        return [
            'always-fails' => [
                'cron' => '* * * * *',
                'handler' => function (PluginContext $context): void {
                    throw new RuntimeException('task boom');
                },
            ],
        ];
    }
}
