<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Health\HealthChecks;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;

/**
 * System health (§8): every check with its state and when it last ran, a button to run them now, and a link to Horizon.
 */
class SystemHealthPage extends Page
{
    protected static ?string $slug = 'system-health';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedHeart;

    protected static ?int $navigationSort = 81;

    protected string $view = 'filament.pages.system-health';

    public static function getNavigationLabel(): string|Htmlable
    {
        return __('insight.health.navigation');
    }

    public static function getNavigationGroup(): ?string
    {
        return __('insight.navigation_group');
    }

    public function getTitle(): string|Htmlable
    {
        return __('insight.health.title');
    }

    public function getSubheading(): string|Htmlable|null
    {
        return __('insight.health.help');
    }

    /**
     * @return array<int, Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('check')
                ->label(__('insight.health.check_now'))
                ->color('primary')
                ->action(function (): void {
                    app(HealthChecks::class)->run();

                    Notification::make()->success()->title(__('insight.health.checked'))->send();
                }),

            Action::make('horizon')
                ->label(__('insight.health.open_horizon'))
                ->color('gray')
                ->url(fn (): string => url(config()->string('horizon.path')))
                ->openUrlInNewTab(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        return [
            'result' => app(HealthChecks::class)->cached(),
        ];
    }
}
