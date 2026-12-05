<?php

declare(strict_types=1);

namespace App\Telegram;

use App\Models\Bot;

/**
 * The commands a bot registers with Telegram (setMyCommands): the system's own, plus the commands of the
 * plugins that are enabled for the bot and registered successfully (§4).
 */
final class BotCommands
{
    public function __construct(private readonly BotRuntime $runtime) {}

    /**
     * @return list<array{command: string, description: string}>
     */
    public function forBot(Bot $bot): array
    {
        $commands = [
            ['command' => 'start', 'description' => __('telegram.commands.start')],
            ['command' => 'help', 'description' => __('telegram.commands.help')],
        ];

        foreach ($this->runtime->make($bot)->registeredPlugins() as $manifest) {
            foreach ($manifest->commands as $command => $description) {
                $commands[] = ['command' => $command, 'description' => $description];
            }
        }

        return $commands;
    }
}
