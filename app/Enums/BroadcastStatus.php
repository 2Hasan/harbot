<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Where a broadcast stands (§7). A draft becomes scheduled or sending. Completed and cancelled are final.
 */
enum BroadcastStatus: string
{
    case Draft = 'draft';
    case Scheduled = 'scheduled';
    case Sending = 'sending';
    case Paused = 'paused';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        $label = __('broadcasts.status.'.$this->value);

        return is_string($label) ? $label : $this->value;
    }

    /**
     * The status color that goes with the word (§12).
     */
    public function color(): string
    {
        return match ($this) {
            self::Sending => 'primary',
            self::Completed => 'success',
            self::Paused => 'warning',
            self::Draft, self::Scheduled, self::Cancelled => 'gray',
        };
    }
}
