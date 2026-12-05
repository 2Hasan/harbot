<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * One recipient of a broadcast (§7). Sent, failed, blocked, and cancelled are final. A recipient is never sent to twice.
 */
enum RecipientStatus: string
{
    case Pending = 'pending';
    case Sending = 'sending';
    case Sent = 'sent';
    case Failed = 'failed';
    case Blocked = 'blocked';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        $label = __('broadcasts.recipient_status.'.$this->value);

        return is_string($label) ? $label : $this->value;
    }
}
