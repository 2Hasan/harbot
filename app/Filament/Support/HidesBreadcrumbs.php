<?php

declare(strict_types=1);

namespace App\Filament\Support;

/**
 * A list page is the top of its section, so a trail that only says "Bots > List" adds nothing.
 */
trait HidesBreadcrumbs
{
    /**
     * @return array<string>
     */
    public function getBreadcrumbs(): array
    {
        return [];
    }
}
