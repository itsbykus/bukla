<?php

namespace App\Http\Middleware;

use App\Models\Tenant;
use App\Tenancy\CurrentTenant;
use App\Tenancy\Rls;
use App\Tenancy\SlugGenerator;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Public tenant pages (/{slug}, /{slug}/magaza, {slug}.{app_domain}): finds the active tenant,
 * sets its context (scope + RLS, never bypass) and its language. Uppercase slugs → 301 lowercase.
 */
final class ResolvePublicTenant
{
    public function __construct(private readonly CurrentTenant $current) {}

    public function handle(Request $request, Closure $next): Response
    {
        $slug = (string) $request->route('slug');
        $lower = mb_strtolower($slug);

        if ($slug !== $lower) {
            $path = preg_replace('#^/'.preg_quote($slug, '#').'(?=/|$)#', '/'.$lower, $request->getPathInfo());

            return redirect()->to($request->getSchemeAndHttpHost().$path, 301);
        }

        abort_if(SlugGenerator::isReserved($slug), 404);

        Rls::setBypass(false);
        $tenant = Tenant::query()->where('slug', $slug)->where('status', 'active')->first();
        abort_if($tenant === null, 404);

        $this->current->set($tenant);
        app()->setLocale(in_array($tenant->locale, config('bukla.locales'), true) ? $tenant->locale : config('app.fallback_locale'));
        $request->attributes->set('tenant', $tenant);

        return $next($request);
    }
}
