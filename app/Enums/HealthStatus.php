<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * The state of one health check (§8). Color is never the only signal: each state also has a word.
 */
enum HealthStatus: string
{
    case Ok = 'ok';
    case Warning = 'warning';
    case Fail = 'fail';

    public function label(): string
    {
        $label = __('insight.health.status.'.$this->value);

        return is_string($label) ? $label : $this->value;
    }
}
