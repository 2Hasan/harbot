<?php

declare(strict_types=1);

namespace App\Providers\Filament;

use App\Design\BotMark;
use App\Design\Palette;
use App\Filament\Search\HarbotGlobalSearchProvider;
use App\Http\Middleware\ApplyInterfaceLocale;
use App\Http\Middleware\RedirectUntilInstalled;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Enums\ThemeMode;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationGroup;
use Filament\Navigation\NavigationItem;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Icons\Heroicon;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\HtmlString;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path($this->panelPath())
            ->login()
            // The profile page is where two-factor sign-in is set up and turned off again (§12, Settings).
            ->profile(isSimple: false)
            ->multiFactorAuthentication([
                AppAuthentication::make()->recoverable(),
            ])
            ->viteTheme('resources/css/filament/admin/theme.css')
            ->defaultThemeMode(ThemeMode::System)
            ->brandName('Harbot')
            ->favicon(asset('favicon.svg'))
            ->brandLogo(new HtmlString(
                '<span style="display:inline-flex;align-items:center;gap:.6rem">'
                .'<span style="display:inline-block;width:1.75rem;height:1.75rem">'
                .str_replace('<svg ', '<svg style="width:100%;height:100%;display:block" ', BotMark::svg(0))
                .'</span>'
                .'<span style="font-family:var(--font-display);font-weight:700">Harbot</span>'
                .'</span>'
            ))
            ->colors([
                // The single accent is saffron. The status colors are separate from it (§12).
                'primary' => Palette::SAFFRON,
                'success' => Palette::SUCCESS,
                'warning' => Palette::WARNING,
                'danger' => Palette::DANGER,
                'gray' => Palette::MINERAL,
                'info' => Palette::MINERAL,
            ])
            ->globalSearch(HarbotGlobalSearchProvider::class)
            ->globalSearchKeyBindings(['command+k', 'ctrl+k'])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            // The overview (OverviewPage) is discovered here and is the home page, at the panel's root path.
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            // The bots come first, then what is done with them, then how the system is doing (§12, Layout). The names are
            // closures: the panel is built before the owner's language is known.
            ->navigationGroups([
                NavigationGroup::make(fn (): string => __('bots.navigation')),
                NavigationGroup::make(fn (): string => __('navigation.manage')),
                NavigationGroup::make(fn (): string => __('navigation.monitor')),
                NavigationGroup::make(fn (): string => __('navigation.system')),
            ])
            ->collapsibleNavigationGroups(false)
            // The Horizon dashboard sits behind the same admin login as the panel (§6).
            ->navigationItems([
                NavigationItem::make(fn (): string => __('operations.panel.horizon'))
                    ->url(fn (): string => url(config()->string('horizon.path')), shouldOpenInNewTab: true)
                    ->icon(Heroicon::OutlinedQueueList)
                    ->group(fn (): string => __('navigation.monitor'))
                    ->sort(40),
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            // No default Filament widgets. The overview is a page of its own, with its charts (§12, Pages).
            ->widgets([])
            ->middleware([
                // The installer guard and the owner's language apply to the panel too (§11, §12).
                RedirectUntilInstalled::class,
                ApplyInterfaceLocale::class,
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }

    /**
     * The panel path from PANEL_PATH in .env (D-015). Falls back to "admin" if the value is not a usable string.
     */
    private function panelPath(): string
    {
        $path = config('panel.path');

        return is_string($path) && $path !== '' ? $path : 'admin';
    }
}
