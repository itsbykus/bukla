<?php

namespace App\Http\Middleware;

use App\Models\TenantDomain;
use App\Tenancy\CurrentTenant;
use App\Tenancy\Rls;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** A tenant's own domain (Faz 7): the same context ResolvePublicTenant sets for {slug}.{app_domain}. */
final class ResolveCustomDomain
{
    public function __construct(private readonly CurrentTenant $current) {}

    public function handle(Request $request, Closure $next): Response
    {
        $tenant = TenantDomain::servedTenant($request->getHost());
        abort_if($tenant === null, 404);

        Rls::setBypass(false);
        $this->current->set($tenant);
        app()->setLocale(in_array($tenant->locale, config('bukla.locales'), true) ? $tenant->locale : config('app.fallback_locale'));
        $request->attributes->set('tenant', $tenant);

        return $next($request);
    }
}
