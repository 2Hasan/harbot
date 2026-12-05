<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * A user's standing with one bot (§5). Blocked and active change on their own. Banned is set by hand, and only lifted by hand.
 */
enum UserStatus: string
{
    case Active = 'active';
    case BlockedBot = 'blocked_bot';
    case Banned = 'banned';

    public function label(): string
    {
        $label = __('users.status.'.$this->value);

        return is_string($label) ? $label : $this->value;
    }
}
