<?php

namespace App\Providers\Filament;

use App\Filament\Vendor\Pages\VendorProfile;
use App\Filament\Vendor\Widgets\VendorStats;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationItem;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Support\Icons\Heroicon;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class VendorPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('vendor')
            ->path('vendor')
            ->profile(VendorProfile::class, isSimple: false)
            ->navigationItems([
                NavigationItem::make('ভেন্ডর প্রোফাইল')->icon(Heroicon::OutlinedUserCircle)->sort(9)
                    ->url(fn () => route('filament.vendor.auth.profile'))
                    ->isActiveWhen(fn () => request()->routeIs('filament.vendor.auth.profile')),
            ])
            ->login()
            ->brandName('Paikarinin ভেন্ডর')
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
            ->discoverResources(in: app_path('Filament/Vendor/Resources'), for: 'App\Filament\Vendor\Resources')
            ->pages([
                Dashboard::class,
            ])
            ->widgets([VendorStats::class])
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
