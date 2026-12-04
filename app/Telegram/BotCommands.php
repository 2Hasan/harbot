<?php

namespace App\Telegram;

/**
 * The commands every bot registers with Telegram (setMyCommands).
 * Phase 3 adds plugin commands; the built-in ones stay here.
 */
final class BotCommands
{
    /**
     * @return list<array{command: string, description: string}>
     */
    public static function all(): array
    {
        return [
            ['command' => 'start', 'description' => __('telegram.commands.start')],
            ['command' => 'help', 'description' => __('telegram.commands.help')],
            ['command' => 'ping', 'description' => __('telegram.commands.ping')],
        ];
    }
}
