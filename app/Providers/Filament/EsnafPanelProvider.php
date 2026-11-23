<?php

namespace App\Providers\Filament;

use App\Filament\Esnaf\Pages\Auth\Register;
use App\Filament\Esnaf\Pages\RegisterTenant;
use App\Filament\Esnaf\Pages\WhatsAppSettings;
use App\Http\Middleware\SetLocale;
use App\Models\Tenant;
use App\Models\WhatsAppConnection;
use App\Tenancy\Middleware\ApplyTenantContext;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Facades\Filament;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\View\PanelsRenderHook;
use Filament\Widgets\AccountWidget;
use Illuminate\Contracts\View\View;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class EsnafPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return BrandsPanel::apply($panel)
            ->id('esnaf')
            ->path('panel')
            ->login()
            ->registration(Register::class)
            ->renderHook(PanelsRenderHook::PAGE_START, fn () => self::whatsappBanner())
            ->passwordReset()
            ->emailVerification()
            ->profile()
            ->multiFactorAuthentication([
                AppAuthentication::make()->recoverable(),
            ])
            ->tenant(Tenant::class, slugAttribute: 'slug', ownershipRelationship: 'tenant')
            ->tenantRegistration(RegisterTenant::class)
            ->tenantMiddleware([ApplyTenantContext::class], isPersistent: true)
            ->discoverResources(in: app_path('Filament/Esnaf/Resources'), for: 'App\Filament\Esnaf\Resources')
            ->discoverPages(in: app_path('Filament/Esnaf/Pages'), for: 'App\Filament\Esnaf\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Esnaf/Widgets'), for: 'App\Filament\Esnaf\Widgets')
            ->widgets([
                AccountWidget::class,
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
                SetLocale::class,
            ], isPersistent: true);
    }

    /** The broken-number warning (spec §9). Not shown when the owner removed the number on purpose. */
    private static function whatsappBanner(): ?View
    {
        $tenant = Filament::getTenant();
        $connection = $tenant instanceof Tenant ? WhatsAppConnection::query()->first() : null;
        if ($connection?->status !== 'disconnected' || $connection->last_error === 'tenant') {
            return null;
        }

        return view('filament.esnaf.whatsapp-banner', [
            'rule' => WhatsAppSettings::ruleText($tenant),
            'url' => WhatsAppSettings::getUrl(tenant: $tenant),
        ]);
    }
}
