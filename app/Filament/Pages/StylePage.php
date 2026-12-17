<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Design\BotMark;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;

/**
 * The style checkpoint (§12, §15 phase 1). Shows the tokens and components for review before other pages are built.
 * Visible only to the signed-in owner, like every panel page.
 */
class StylePage extends Page
{
    protected string $view = 'filament.pages.style';

    // An internal reference (§12), open at /style for whoever works on the design. It is not in the navigation.
    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $slug = 'style';

    public static function getNavigationLabel(): string|Htmlable
    {
        return __('app.style.title');
    }

    public function getTitle(): string|Htmlable
    {
        return __('app.style.title');
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        return [
            'marks' => collect([
                ['username' => 'harbot_ping', 'telegram_id' => 100000001],
                ['username' => 'harbot_sales', 'telegram_id' => 200000002],
                ['username' => 'harbot_support', 'telegram_id' => 300000003],
                ['username' => 'harbot_news', 'telegram_id' => 400000004],
            ])->map(fn (array $bot) => $bot + ['svg' => BotMark::svg($bot['telegram_id'])]),
        ];
    }
}
