<?php

declare(strict_types=1);

namespace App\Operations;

/**
 * What flood control decided about one update (§6).
 */
enum FloodDecision: string
{
    /** Under the limit: the update is handled as usual. */
    case Allowed = 'allowed';

    /** Just over the limit: the update is ignored, the user is told once, and the cooldown starts. */
    case Limited = 'limited';

    /** Still in the cooldown: the update is ignored without a reply. */
    case Cooling = 'cooling';
}
