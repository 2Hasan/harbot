<?php

declare(strict_types=1);

namespace App\Users;

use RuntimeException;

/**
 * An owner account already exists, so a second one is refused (§11).
 */
final class OwnerExists extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('An owner account already exists.');
    }
}
