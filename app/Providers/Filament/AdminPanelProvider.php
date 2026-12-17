<?php

namespace App\Providers\Filament;

use App\Filament\Pages\Dashboard;
use App\Filament\Pages\Duty;
use App\Filament\Pages\EditProfile;
use App\Filament\Pages\Login;
use App\Filament\Resources\EggDistributions\EggDistributionResource;
use App\Filament\Resources\Shifts\ShiftResource;
use BezhanSalleh\FilamentShield\FilamentShieldPlugin;
use Filament\Actions\Action;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Support\Icons\Heroicon;
use Filament\View\PanelsRenderHook;
use Hammadzafar05\MobileBottomNav\MobileBottomNav;
use Hammadzafar05\MobileBottomNav\MobileBottomNavItem;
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
            ->login(Login::class)
            ->passwordReset()
            // Members change their own name, email, and password here (user menu).
            ->profile(EditProfile::class, isSimple: false)
            ->colors([
                // Garden green; amber stays for warnings, morning shifts, and admin badges.
                'primary' => Color::hex('#15803d'),
            ])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->middleware([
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
            ])
            ->renderHook(PanelsRenderHook::HEAD_END, fn () => view('filament.compact-rows').view('filament.action-button').view('filament.garden-theme').(config('kebun.force_mobile') ? view('filament.mobile-only') : ''))
            // The member guide (Bahasa Indonesia), opened from the user menu and from the login page.
            ->userMenuItems([
                Action::make('guide')->label('User guide')->icon(Heroicon::OutlinedBookOpen)->url(fn () => route('guide'), shouldOpenInNewTab: true),
            ])
            ->renderHook(PanelsRenderHook::AUTH_LOGIN_FORM_AFTER, fn () => view('filament.login-guide-link'))
            ->databaseNotifications()
            ->plugins([
                FilamentShieldPlugin::make(),
                // Home, Schedule, the raised Action button in the middle, Eggs, and More.
                MobileBottomNav::make()->items([
                    MobileBottomNavItem::make('Home')
                        ->icon(Heroicon::OutlinedHome)
                        ->url(fn () => Dashboard::getUrl())
                        ->isActive(fn () => request()->routeIs(Dashboard::getRouteName())),
                    MobileBottomNavItem::make('Schedule')
                        ->icon(Heroicon::OutlinedCalendarDays)
                        ->url(fn () => ShiftResource::getUrl('index'))
                        ->isActive(fn () => request()->routeIs('filament.admin.resources.shifts.*')),
                    MobileBottomNavItem::make('Action')
                        ->icon(Heroicon::OutlinedClipboardDocumentCheck)
                        ->url(fn () => Duty::buttonUrl())
                        ->isActive(fn () => request()->routeIs(Duty::getRouteName(), 'filament.admin.resources.shift-reports.create'))
                        // A dot while my shift is waiting for its report.
                        ->badge(fn () => Duty::shiftToReport() ? 1 : null, 'danger'),
                    MobileBottomNavItem::make('Eggs')
                        ->icon(Heroicon::OutlinedGift)
                        ->url(fn () => EggDistributionResource::getUrl('index'))
                        ->isActive(fn () => request()->routeIs('filament.admin.resources.egg-distributions.*')),
                ]),
            ]);
    }
}
