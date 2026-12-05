<?php

declare(strict_types=1);

namespace App\Enums;

enum MessageDirection: string
{
    /** Sent by the user to the bot. */
    case In = 'in';

    /** Sent by the bot. */
    case Out = 'out';
}
