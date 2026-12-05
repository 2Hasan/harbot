<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Overview\OverviewSummary;
use BackedEnum;
use Filament\Pages\Dashboard;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;

/**
 * The overview (§12, Pages): what needs attention first, then what the bots did in the last 24 hours and how the
 * messages move over time. It is the panel's home page.
 */
class OverviewPage extends Dashboard
{
    protected string $view = 'filament.pages.overview';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedHome;

    public static function getNavigationLabel(): string|Htmlable
    {
        return __('overview.navigation');
    }

    public function getTitle(): string|Htmlable
    {
        return __('overview.title');
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        return [
            'summary' => app(OverviewSummary::class)->build(),
        ];
    }
}
