<?php

declare(strict_types=1);

namespace App\Overview;

/**
 * One thing on the overview that needs the operator's attention, with the page that deals with it.
 */
final readonly class AttentionItem
{
    /**
     * @param  'danger'|'warning'|'neutral'  $tone
     */
    public function __construct(
        public string $label,
        public int $count,
        public string $url,
        public string $tone,
    ) {}
}
