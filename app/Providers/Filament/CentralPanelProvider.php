<?php

namespace App\Providers\Filament;

use App\Filament\Auth\Login;
use App\Filament\Central\Pages\CentralDashboard;
use App\Filament\Central\Pages\CentralExpedientePage;
use App\Filament\Central\Pages\CentralReportsPage;
use App\Filament\Central\Pages\ChangePassword;
use App\Http\Middleware\EnsurePasswordChanged;
use App\Http\Middleware\ResolveCentralTenant;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationGroup;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class CentralPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('central')
            ->path('central')
            ->login(Login::class)
            ->brandName('Checador · Central')
            ->colors([
                'primary' => Color::hex('#0F172A'),
            ])
            ->navigationGroups([
                NavigationGroup::make('Catálogo'),
                NavigationGroup::make('Operación'),
                NavigationGroup::make('Catálogos'),
                NavigationGroup::make('Reportes'),
                NavigationGroup::make('Documentos'),
                NavigationGroup::make('Sistema'),
            ])
            ->discoverResources(in: app_path('Filament/Central/Resources'), for: 'App\Filament\Central\Resources')
            ->pages([
                CentralDashboard::class,
                CentralReportsPage::class,
                CentralExpedientePage::class,
                ChangePassword::class,
            ])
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
                EnsurePasswordChanged::class,
                ResolveCentralTenant::class,
            ], isPersistent: true);
    }
}
