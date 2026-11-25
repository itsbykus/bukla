<?php

namespace App\Providers\Filament;

use App\Auth\Impersonation;
use App\Auth\RequireOwnerMfa;
use App\Filament\Esnaf\Pages\Auth\Register;
use App\Filament\Esnaf\Pages\RegisterTenant;
use App\Filament\Esnaf\Pages\WhatsAppSettings;
use App\Filament\Pages\EditProfile;
use App\Http\Middleware\SetLocale;
use App\Livewire\TenantDatabaseNotifications;
use App\Models\Tenant;
use App\Models\WhatsAppConnection;
use App\Panel\Visibility;
use App\Tenancy\Middleware\ApplyTenantContext;
use App\Tenancy\Middleware\RedirectToSetup;
use Filament\Actions\Action;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Facades\Filament;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Icons\Heroicon;
use Filament\View\PanelsRenderHook;
use Illuminate\Contracts\View\View;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\HtmlString;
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
            // The bell (new bookings and sales) and, once VAPID keys are set, push to the phone.
            ->databaseNotifications(livewireComponent: TenantDatabaseNotifications::class)
            ->databaseNotificationsPollingInterval('30s')
            ->renderHook(PanelsRenderHook::BODY_END, fn () => self::pushEnabled() ? view('filament.esnaf.push-toggle') : null)
            ->renderHook(PanelsRenderHook::BODY_START, fn () => Impersonation::active() ? view('filament.esnaf.impersonation-banner') : null)
            ->userMenuItems([
                // While a superadmin views the panel, "Çıkış" leaves the view only; Filament's logout would end the admin session too.
                'logout' => fn (Action $action) => $action->url(fn () => Impersonation::active() ? route('impersonation.stop') : Filament::getLogoutUrl()),
                Action::make('push-on')->label(fn () => __('panel.notifications.enable'))->icon(Heroicon::OutlinedBellAlert)
                    ->alpineClickHandler('buklaPush.enable()')->visible(fn () => self::pushEnabled()),
                Action::make('push-off')->label(fn () => __('panel.notifications.disable'))->icon(Heroicon::OutlinedBellSlash)
                    ->alpineClickHandler('buklaPush.disable()')->visible(fn () => self::pushEnabled()),
            ])
            ->passwordReset()
            ->emailVerification()
            ->profile(EditProfile::class)
            // "Required" only for whom RequireOwnerMfa says (owners with payout details), not for everyone.
            ->multiFactorAuthentication([
                AppAuthentication::make()->recoverable(),
            ], isRequired: true)
            ->multiFactorAuthenticationRequiredMiddlewareName(RequireOwnerMfa::class)
            ->renderHook(PanelsRenderHook::SIMPLE_PAGE_START, fn () => request()->routeIs('filament.esnaf.auth.multi-factor-authentication.set-up-required')
                ? new HtmlString('<p style="margin: 0 0 1rem; font-size: 0.875rem; text-align: center">'.e(__('panel.mfa.payout_note')).'</p>') : null)
            ->tenant(Tenant::class, slugAttribute: 'slug', ownershipRelationship: 'tenant')
            ->tenantRegistration(RegisterTenant::class)
            ->tenantMiddleware([ApplyTenantContext::class], isPersistent: true)
            ->tenantMiddleware([RedirectToSetup::class]) // page loads only; Livewire calls are not redirected
            ->discoverResources(in: app_path('Filament/Esnaf/Resources'), for: 'App\Filament\Esnaf\Resources')
            ->discoverPages(in: app_path('Filament/Esnaf/Pages'), for: 'App\Filament\Esnaf\Pages')
            // "Bugün" (Pages/Today, discovered above) is the home page in place of Filament's dashboard.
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

    private static function pushEnabled(): bool
    {
        return filled(config('services.webpush.public_key'));
    }

    /** The broken-number warning (spec §9), for the owner only. Not shown when the owner removed the number on purpose. */
    private static function whatsappBanner(): ?View
    {
        $tenant = Filament::getTenant();
        $connection = $tenant instanceof Tenant && Visibility::isOwner() ? WhatsAppConnection::query()->first() : null;
        if ($connection?->status !== 'disconnected' || $connection->last_error === 'tenant') {
            return null;
        }

        return view('filament.esnaf.whatsapp-banner', [
            'rule' => WhatsAppSettings::ruleText($tenant),
            'url' => WhatsAppSettings::getUrl(tenant: $tenant),
        ]);
    }
}
