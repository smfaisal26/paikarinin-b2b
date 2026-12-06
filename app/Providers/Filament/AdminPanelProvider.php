<?php

namespace App\Providers\Filament;

use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Widgets\AccountWidget;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->login()
            ->brandName('Paikarinin Admin')
            ->brandLogo(fn () => asset('images/logo.png'))
            ->brandLogoHeight('2.75rem')
            ->favicon(fn () => asset('favicon.ico'))
            ->colors([
                // Brand maroon #800000 as the 600 shade (buttons), not Filament's generic lightness.
                'primary' => array_map(fn (string $hex) => Color::convertToOklch($hex), [
                    50 => '#fdf2f2', 100 => '#fbe3e3', 200 => '#f5c2c2', 300 => '#e99393',
                    400 => '#d35b5b', 500 => '#b02a2a', 600 => '#800000', 700 => '#6b0000',
                    800 => '#560000', 900 => '#420000', 950 => '#2a0000',
                ]),
            ])
            ->font('Hind Siliguri')
            ->sidebarCollapsibleOnDesktop()
            ->navigationGroups(['অর্ডার', 'ক্যাটালগ', 'কাস্টমার', 'সেটিংস'])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->widgets([
                AccountWidget::class,
            ])
            ->middleware([
                DisableBladeIconComponents::class,
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                AuthenticateSession::class,
                SubstituteBindings::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }
}
