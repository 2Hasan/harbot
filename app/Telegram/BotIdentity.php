<?php

declare(strict_types=1);

namespace App\Telegram;

/**
 * The fields of a bot's getMe response that the panel keeps.
 */
final readonly class BotIdentity
{
    public function __construct(
        public int $id,
        public ?string $username,
        public string $firstName,
    ) {}
}
