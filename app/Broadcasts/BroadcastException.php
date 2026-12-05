<?php

declare(strict_types=1);

namespace App\Broadcasts;

use RuntimeException;

/**
 * A refusal the panel can show as it is. The message is already translated for the operator.
 */
final class BroadcastException extends RuntimeException {}
