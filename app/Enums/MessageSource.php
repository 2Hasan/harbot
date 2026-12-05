<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Where an outgoing message came from (§5). Captured centrally, so no sender has to log anything itself.
 */
enum MessageSource: string
{
    case Plugin = 'plugin';
    case Broadcast = 'broadcast';
    case Panel = 'panel';
    case Task = 'task';
    case System = 'system';

    public function label(): string
    {
        $label = __('users.sources.'.$this->value);

        return is_string($label) ? $label : $this->value;
    }
}
