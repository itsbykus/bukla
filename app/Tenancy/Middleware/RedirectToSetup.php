<?php

namespace App\Tenancy\Middleware;

use App\Filament\Esnaf\Pages\SetupWizard;
use App\Models\Tenant;
use Closure;
use Filament\Facades\Filament;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Esnaf panel: an owner whose setup is not finished opens the setup wizard instead of any other
 * page (spec §12). Staff and the wizard / profile pages pass through.
 */
final class RedirectToSetup
{
    public function handle(Request $request, Closure $next): Response
    {
        $tenant = Filament::getTenant();

        if ($tenant instanceof Tenant && $tenant->setup_completed_at === null && $request->isMethod('GET')
            && ! $request->routeIs(SetupWizard::getRouteName(), '*.auth.*')
            && $request->user()?->isOwnerOf($tenant)) {
            return redirect(SetupWizard::getUrl(tenant: $tenant));
        }

        return $next($request);
    }
}
