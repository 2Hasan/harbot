<?php

namespace App\Enums;

/**
 * Whether a bot receives updates. Deleting a bot is separate: it is a soft delete (§3).
 */
enum BotStatus: string
{
    case Active = 'active';
    case Paused = 'paused';

    public function label(): string
    {
        return __('bots.status.'.$this->value);
    }
}
