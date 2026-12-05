<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * What became of one update (§8). Handled: a handler took it and returned. Failed: a handler threw. Unhandled: nothing took it.
 * Skipped: a pipeline stage stopped it before any handler ran (a banned user, an edit, flood control, or maintenance).
 */
enum UpdateResult: string
{
    case Handled = 'handled';
    case Unhandled = 'unhandled';
    case Failed = 'failed';
    case Skipped = 'skipped';

    public function label(): string
    {
        $label = __('insight.results.'.$this->value);

        return is_string($label) ? $label : $this->value;
    }
}
